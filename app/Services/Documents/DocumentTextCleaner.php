<?php

namespace App\Services\Documents;

class DocumentTextCleaner
{
    public function clean(string $text): string
    {
        $text = strtr($text, [
            'â€™' => '’', 'â€˜' => '‘', 'â€œ' => '“', 'â€'."\u{009D}" => '”',
            'â€“' => '–', 'â€”' => '—', 'â€¦' => '…', 'â€¢' => '•',
        ]);
        $text = preg_replace_callback('/(?:[ÃÂ][\x{0080}-\x{00BF}])+/u', function (array $match): string {
            $decoded = mb_convert_encoding($match[0], 'Windows-1252', 'UTF-8');

            return mb_check_encoding($decoded, 'UTF-8') ? $decoded : $match[0];
        }, $text) ?? $text;
        $text = str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n\n"], $text);
        $text = preg_replace('/(?<=\p{L})\x{00AD}\n[ \t]*(?=\p{Ll})/u', '', $text) ?? $text;
        $text = str_replace(['ﬀ', 'ﬁ', 'ﬂ', 'ﬃ', 'ﬄ', "\u{00AD}", "\u{200B}", "\u{FEFF}"], ['ff', 'fi', 'fl', 'ffi', 'ffl', '', ' ', ''], $text);
        $text = preg_replace('/[\p{Zs}\t]+/u', ' ', $text) ?? $text;

        if (! $this->hasExcessivePrivateUseCharacters($text)) {
            $text = preg_replace('/\p{Co}/u', ' ', $text) ?? $text;
        }

        $text = preg_replace('/(?<=\p{L}{2})-\n[ \t]*(?=\p{Ll}{2})/u', '', $text) ?? $text;

        return preg_replace('/(?<=\p{Ll})\n[ \t]*(?=\p{Ll})/u', ' ', $text) ?? $text;
    }

    public function hasEncodingArtifacts(string $text): bool
    {
        return ! mb_check_encoding($text, 'UTF-8') || $this->hasExcessivePrivateUseCharacters($text)
            || preg_match('/[\x{FFFD}\x00-\x08\x0B\x0E-\x1F]|\(cid:\d+\)|(?:Ã|Â)[\x{0080}-\x{00BF}]|â€[™œž“”˜]/u', $text) === 1;
    }

    private function hasExcessivePrivateUseCharacters(string $text): bool
    {
        $count = preg_match_all('/\p{Co}/u', $text);

        return $count === false || $count > intdiv(mb_strlen($text), 1000);
    }

    public function readableWord(string $word): bool
    {
        $usesLatinLetters = preg_match('/^[\p{Latin}\p{M}-]+$/u', $word) === 1;

        return (! $usesLatinLetters || mb_strlen($word) <= 30)
            && preg_match('/(\p{L})\1{4,}/iu', $word) !== 1
            && preg_match('/\p{Ll}\p{Lu}\p{Ll}\p{Lu}/u', $word) !== 1
            && (! $usesLatinLetters || mb_strlen($word) < 4 || preg_match('/^[A-Z]{2,8}$/', $word) === 1 || $word === 'sqrt' || preg_match('/[aeiouyáéíóúàèìòùäëïöü]/iu', $word) === 1);
    }

    public function garbled(string $text): bool
    {
        if ($this->hasEncodingArtifacts($text)) {
            return true;
        }
        foreach (preg_split('/\n\s*\n/u', $text) as $paragraph) {
            preg_match_all('/\p{L}[\p{L}\p{M}]*(?:-\p{L}[\p{L}\p{M}]*)*/u', $paragraph, $matches);
            $words = $matches[0];
            $invalid = array_filter($words, fn (string $word): bool => ! $this->readableWord($word));
            if (count($words) >= 6 && count($invalid) / count($words) > 0.75) {
                return true;
            }
        }

        return false;
    }

    public function readable(string $text): bool
    {
        if ($this->hasEncodingArtifacts($text)) {
            return false;
        }
        preg_match_all('/\p{L}[\p{L}\p{M}]*(?:-\p{L}[\p{L}\p{M}]*)*/u', $text, $matches);
        $words = array_filter($matches[0], fn (string $word): bool => mb_strlen($word) >= 2);
        $readable = array_filter($words, $this->readableWord(...));

        $hasWords = count($words) >= 3 || preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}]{6,}/u', $text) === 1;

        return $hasWords && count($words) > 0 && count($readable) / count($words) >= 0.85;
    }

    /** @return list<string> */
    public function split(string $text, int $limit): array
    {
        $parts = [];
        while (mb_strlen($text) > $limit) {
            $length = $this->boundary($text, $limit);
            $parts[] = mb_substr($text, 0, $length);
            $text = mb_substr($text, $length);
        }
        if ($text !== '') {
            $parts[] = $text;
        }

        return $parts;
    }

    public function boundary(string $text, int $limit): int
    {
        $part = mb_substr($text, 0, $limit);
        foreach (["\n\n", '. ', "\n", ' '] as $separator) {
            $position = mb_strrpos($part, $separator);
            if ($position !== false && $position >= $limit / 2) {
                return $position + mb_strlen($separator);
            }
        }

        return $limit;
    }
}
