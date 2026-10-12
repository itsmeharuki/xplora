<?php

namespace App\Services\Documents;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use Smalot\PdfParser\Parser;
use ZipArchive;

class DocumentTextExtractor
{
    /** @return list<string> */
    public static function extensions(): array
    {
        return class_exists(Parser::class) ? ['pdf', 'docx', 'txt'] : ['docx', 'txt'];
    }

    public function extract(string $path, string $extension): string
    {
        $text = match ($extension) {
            'txt' => file_get_contents($path),
            'docx' => $this->word($path),
            'pdf' => $this->pdf($path),
            default => throw new RuntimeException('This document format is not supported.'),
        };
        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')) {
            throw new RuntimeException('The document must contain readable UTF-8 text. Save it as a new PDF, DOCX, or UTF-8 text file and upload again.');
        }
        $text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text);
        $text = trim(preg_replace('/[\t ]+\n/u', "\n", $text) ?? $text);
        if (mb_strlen($text) < 20) {
            throw new RuntimeException('No readable lesson text was found. Scanned or image-only PDFs need to be converted to searchable text before uploading.');
        }
        if (mb_strlen($text) > 100000) {
            throw new RuntimeException('This document is too long for one topic. Split it into documents of up to 100,000 characters and upload each as a separate topic.');
        }

        return $text;
    }

    private function pdf(string $path): string
    {
        if (! class_exists(Parser::class)) {
            throw new RuntimeException('PDF processing is not available yet. Ask the administrator to install the PDF parser, or upload a DOCX or TXT document.');
        }

        return (new Parser)->parseFile($path)->getText();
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
            $text = '';
            foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $node) {
                $text .= match ($node->localName) {
                    'tab' => "\t", 'br' => "\n", default => $node->textContent,
                };
            }
            if (trim($text) !== '') {
                $paragraphs[] = $text;
            }
        }

        return implode("\n\n", $paragraphs);
    }
}
