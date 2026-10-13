<?php

namespace App\Services\Documents;

use DOMDocument;
use DOMNode;
use DOMXPath;
use Generator;
use RuntimeException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use XMLReader;
use ZipArchive;

class DocumentTextExtractor
{
    public function __construct(private readonly DocumentTextCleaner $cleaner) {}

    /** @return list<string> */
    public static function extensions(): array
    {
        return class_exists(Parser::class) ? ['pdf', 'docx', 'docs', 'txt'] : ['docx', 'docs', 'txt'];
    }

    public function extract(string $path, string $extension): string
    {
        $text = match ($extension) {
            'txt' => implode('', iterator_to_array($this->textBlocks($path))),
            'docx', 'docs' => $this->word($path),
            'pdf' => $this->pdf($path),
            default => throw new RuntimeException('This document format is not supported.'),
        };
        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')) {
            throw new RuntimeException('The document must contain readable UTF-8 text. Save it as a new PDF, DOCX, or UTF-8 text file and upload again.');
        }
        $text = $this->cleaner->clean($text);
        $text = trim(preg_replace('/[\t ]+\n/u', "\n", $text) ?? $text);
        if (mb_strlen($text) < 20) {
            throw new RuntimeException('No readable lesson text was found. Scanned or image-only PDFs need to be converted to searchable text before uploading.');
        }
        $this->assertReadable($text);

        return $text;
    }

    /** @return Generator<int, string> */
    public function chunks(string $path, string $extension): Generator
    {
        if ($extension === 'pdf') {
            foreach ($this->cleaner->split($this->extract($path, $extension), (int) config('xplora.documents.category_characters')) as $chunk) {
                yield $chunk;
            }

            return;
        }
        $source = in_array($extension, ['docx', 'docs'], true) ? $this->wordParagraphs($path) : $this->textBlocks($path);
        $buffer = '';
        $characters = 0;
        $readable = false;
        $limit = (int) config('xplora.documents.category_characters');
        foreach ($source as $block) {
            $buffer .= $block;
            while (mb_strlen($buffer) > $limit) {
                $length = $this->cleaner->boundary($buffer, $limit);
                $chunk = $this->cleaner->clean(mb_substr($buffer, 0, $length));
                $this->assertReadable($chunk);
                $readable = true;
                $characters += mb_strlen($chunk);
                yield $chunk;
                $buffer = mb_substr($buffer, $length);
            }
        }
        $buffer = rtrim($this->cleaner->clean($buffer));
        if ($characters + mb_strlen($buffer) < 20) {
            throw new RuntimeException('No readable lesson text was found. Scanned or image-only PDFs need to be converted to searchable text before uploading.');
        }
        if ($buffer !== '') {
            if ($this->cleaner->garbled($buffer) || (! $readable && ! $this->cleaner->readable($buffer) && ! $this->hasMath($buffer))) {
                $this->unreadable();
            }
            yield $buffer;
        }
    }

    private function assertReadable(string $text): void
    {
        if ($this->cleaner->garbled($text) || (! $this->cleaner->readable($text) && ! $this->hasMath($text))) {
            $this->unreadable();
        }
    }

    private function hasMath(string $text): bool
    {
        return preg_match('/(?:\d\s*[+*×÷\/−-]\s*\d|[a-z]\s*[+−-]\s*\d\s*=)/u', $text) === 1;
    }

    private function unreadable(): never
    {
        throw new RuntimeException('The module text contains unreadable or corrupted characters. Export a searchable PDF or DOCX with embedded fonts, or run OCR on scanned pages, then upload the corrected document. No assessment was generated from this text.');
    }

    /** @return Generator<int, string> */
    private function textBlocks(string $path): Generator
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The text document could not be opened.');
        }
        $first = true;
        $pending = '';
        try {
            $prefix = fread($stream, 4);
            rewind($stream);
            $encoding = match (true) {
                str_starts_with($prefix, "\xFF\xFE\x00\x00") => 'UTF-32LE',
                str_starts_with($prefix, "\x00\x00\xFE\xFF") => 'UTF-32BE',
                str_starts_with($prefix, "\xFF\xFE") => 'UTF-16LE',
                str_starts_with($prefix, "\xFE\xFF") => 'UTF-16BE',
                default => null,
            };
            if ($encoding !== null && stream_filter_append($stream, 'convert.iconv.'.$encoding.'/UTF-8', STREAM_FILTER_READ) === false) {
                throw new RuntimeException('The document encoding could not be converted to UTF-8. Save it as UTF-8 text and upload again.');
            }
            while (! feof($stream)) {
                $raw = $pending.fread($stream, 65536);
                if ($raw === '') {
                    continue;
                }
                $block = feof($stream) ? $raw : mb_strcut($raw, 0, max(0, strlen($raw) - 4), 'UTF-8');
                $pending = substr($raw, strlen($block));
                if (! mb_check_encoding($block, 'UTF-8')) {
                    throw new RuntimeException('The document must contain readable UTF-8 text.');
                }
                $block = str_replace(["\r\n", "\r"], ["\n", "\n"], $block);
                if ($first && str_starts_with($block, "\xEF\xBB\xBF")) {
                    $block = substr($block, 3);
                }
                yield $first ? ltrim($block) : $block;
                $first = false;
            }
        } finally {
            fclose($stream);
        }
    }

    /** @return Generator<int, string> */
    private function wordParagraphs(string $path): Generator
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException('The Word document could not be opened. Save it as a new .docx file and upload again.');
        }
        $temporary = tempnam(sys_get_temp_dir(), 'xplora-word-');
        try {
            $source = $archive->getStream('word/document.xml');
            if ($source === false) {
                throw new RuntimeException('The Word document content could not be read.');
            }
            $output = fopen($temporary, 'wb');
            try {
                stream_copy_to_stream($source, $output);
            } finally {
                fclose($source);
                fclose($output);
            }
            $reader = new XMLReader;
            $previous = libxml_use_internal_errors(true);
            try {
                if (! $reader->open($temporary, null, LIBXML_NONET)) {
                    throw new RuntimeException('The Word document content could not be read.');
                }
                $first = true;
                while ($reader->read()) {
                    if ($reader->nodeType === XMLReader::DOC_TYPE) {
                        throw new RuntimeException('Word documents containing external declarations are not supported.');
                    }
                    if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'p'
                        || $reader->namespaceURI !== 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') {
                        continue;
                    }
                    $document = new DOMDocument;
                    $paragraph = $reader->expand($document);
                    if ($paragraph === false) {
                        throw new RuntimeException('The Word document paragraph could not be read.');
                    }
                    $text = $this->wordText($paragraph);
                    if (trim($text) !== '') {
                        yield ($first ? '' : "\n\n").$text;
                        $first = false;
                    }
                }
                if (libxml_get_errors() !== []) {
                    throw new RuntimeException('The Word document XML is invalid. Save a new copy and upload again.');
                }
            } finally {
                $reader->close();
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        } finally {
            $archive->close();
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private function pdf(string $path): string
    {
        if (! class_exists(Parser::class)) {
            throw new RuntimeException('PDF processing is not available yet. Ask the administrator to install the PDF parser, or upload a DOCX or TXT document.');
        }

        $config = new Config;
        $config->setRetainImageContent(false);

        return (new Parser(config: $config))->parseFile($path)->getText();
    }

    private function word(string $path): string
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException('The Word document could not be opened. Save it as a new .docx file and upload again.');
        }
        try {
            $entry = $archive->statName('word/document.xml');
            if ($entry === false || $entry['size'] > 2000000) {
                throw new RuntimeException('The Word document is invalid or too large to process.');
            }
            $xml = $archive->getFromName('word/document.xml');
        } finally {
            $archive->close();
        }
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            if (! is_string($xml) || ! $document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
                throw new RuntimeException('The Word document content could not be read.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = [];
        foreach ($xpath->query('//w:body//w:p') as $paragraph) {
            $text = $this->wordText($paragraph);
            if (trim($text) !== '') {
                $paragraphs[] = $text;
            }
        }

        return implode("\n\n", $paragraphs);
    }

    /** Preserve Word text runs and native equations without joining their operands. */
    private function wordText(DOMNode $node): string
    {
        $word = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $math = 'http://schemas.openxmlformats.org/officeDocument/2006/math';
        if ($node->namespaceURI === $word) {
            if ($node->localName === 't') {
                return $node->textContent;
            }
            if (in_array($node->localName, ['del', 'instrText'], true)) {
                return '';
            }
            if (in_array($node->localName, ['tab', 'br', 'cr', 'noBreakHyphen'], true)) {
                return match ($node->localName) {
                    'tab' => ' ', 'noBreakHyphen' => '-', default => "\n",
                };
            }
        }
        if ($node->namespaceURI === $math && $node->localName === 't') {
            return $node->textContent;
        }
        $parts = [];
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $content = $this->wordText($child);
                $parts[$child->localName][] = $content;
                $text .= $content;
            }
        }
        $part = fn (string $name): string => implode('', $parts[$name] ?? []);
        if ($node->namespaceURI === $math) {
            $expression = match ($node->localName) {
                'f' => '('.$part('num').')/('.$part('den').')',
                'sSup' => $part('e').'^('.$part('sup').')',
                'sSub' => $part('e').'_('.$part('sub').')',
                'sSubSup' => $part('e').'_('.$part('sub').')^('.$part('sup').')',
                'rad' => $part('deg') === '' ? 'sqrt('.$part('e').')' : 'root('.$part('deg').', '.$part('e').')',
                'd' => '('.implode(', ', $parts['e'] ?? []).')',
                default => null,
            };
            if ($expression !== null) {
                return $expression;
            }
        }

        return $node->namespaceURI === $math && $node->localName === 'oMath' ? ' '.$text.' ' : $text;
    }
}
