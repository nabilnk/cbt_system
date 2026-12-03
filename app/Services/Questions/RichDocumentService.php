<?php

namespace App\Services\Questions;

use Closure;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Limited authoring markup. Never accepts executable HTML or arbitrary URLs. */
class RichDocumentService
{
    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['source' => $message]);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Non-nested inline marks. Everything outside a recognized mark is literal. */
    private function inline(string $text): array
    {
        $tokens = preg_split(
            '/(\*\*[^*\n]+\*\*|__[^_\n]+__|(?<!\*)\*[^*\n]+\*(?!\*))/u',
            $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
        );
        $plain = '';
        $html = '';
        foreach ($tokens ?: [] as $token) {
            $tag = null;
            $value = $token;
            if (preg_match('/\A\*\*([^*]+)\*\*\z/u', $token, $match)) {
                $tag = 'strong'; $value = $match[1];
            } elseif (preg_match('/\A__([^_]+)__\z/u', $token, $match)) {
                $tag = 'u'; $value = $match[1];
            } elseif (preg_match('/\A\*([^*]+)\*\z/u', $token, $match)) {
                $tag = 'em'; $value = $match[1];
            }
            $plain .= $value;
            $escaped = $this->escape($value);
            $html .= $tag === null ? $escaped : "<$tag>$escaped</$tag>";
        }
        return ['plain' => $plain, 'html' => $html];
    }

    public function parse(string $source): array
    {
        if (! mb_check_encoding($source, 'UTF-8') || mb_strlen($source) > 16000
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $source)) {
            $this->invalid('Isi format tidak valid atau terlalu panjang.');
        }
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $source));
        if (count($lines) > 160) {
            $this->invalid('Maksimal 160 baris.');
        }

        $blocks = [];
        $plain = [];
        $mediaIds = [];
        $mathCount = 0;
        for ($i = 0; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            if ($line === '') { continue; }

            if (str_starts_with($line, '::literal ')) {
                $value = substr($line, 10);
                $blocks[] = ['type' => 'p', 'html' => $this->escape($value)];
                $plain[] = $value;
                continue;
            }

            if (str_starts_with($line, '::image')) {
                if (! preg_match('/\A::image ([1-9][0-9]{0,14}) (.+)\z/u', $line, $match)
                    || mb_strlen(trim($match[2])) > 200 || trim($match[2]) === '') {
                    $this->invalid('Gambar memerlukan ID dan deskripsi (maksimal 200 karakter).');
                }
                $id = (int) $match[1];
                $alt = trim($match[2]);
                $mediaIds[] = $id;
                if (count($mediaIds) > 10) { $this->invalid('Maksimal 10 gambar per bagian.'); }
                $blocks[] = ['type' => 'image', 'id' => $id, 'alt' => $alt];
                $plain[] = $alt;
                continue;
            }

            if (str_starts_with($line, '::math')) {
                $tex = str_starts_with($line, '::math ') ? trim(substr($line, 7)) : '';
                if ($tex === '' || mb_strlen($tex) > 400 || ++$mathCount > 8) {
                    $this->invalid('Rumus wajib diisi, maksimal 400 karakter dan 8 rumus per bagian.');
                }
                $blocks[] = ['type' => 'math', 'tex' => $tex];
                $plain[] = $tex;
                continue;
            }

            if (str_starts_with($line, '|') && str_ends_with($line, '|')) {
                $rows = [];
                $columns = null;
                do {
                    $cells = array_map('trim', explode('|', substr($line, 1, -1)));
                    $columns ??= count($cells);
                    if ($columns < 2 || $columns > 8 || count($cells) !== $columns
                        || count($rows) >= 20) {
                        $this->invalid('Tabel harus memiliki 2–8 kolom yang konsisten dan maksimal 20 baris.');
                    }
                    $formatted = array_map(fn ($cell) => $this->inline($cell), $cells);
                    $rows[] = array_column($formatted, 'html');
                    $plain[] = implode(' | ', array_column($formatted, 'plain'));
                    $next = trim($lines[$i + 1] ?? '');
                    if (! str_starts_with($next, '|') || ! str_ends_with($next, '|')) { break; }
                    $line = $next; $i++;
                } while (true);
                if (count($rows) < 2) { $this->invalid('Tabel memerlukan judul kolom dan minimal satu baris data.'); }
                $blocks[] = ['type' => 'table', 'rows' => $rows];
                continue;
            }

            if (preg_match('/\A(?:- |[0-9]+\. )(.+)\z/u', $line, $match)) {
                $ordered = ! str_starts_with($line, '- ');
                $items = [];
                do {
                    $item = $this->inline($match[1]);
                    $items[] = $item['html'];
                    $plain[] = $item['plain'];
                    $next = trim($lines[$i + 1] ?? '');
                    $pattern = $ordered ? '/\A[0-9]+\. (.+)\z/u' : '/\A- (.+)\z/u';
                    if (! preg_match($pattern, $next, $match)) { break; }
                    $i++;
                } while (true);
                $blocks[] = ['type' => $ordered ? 'ol' : 'ul', 'items' => $items];
                continue;
            }

            $item = $this->inline($line);
            $blocks[] = ['type' => 'p', 'html' => $item['html']];
            $plain[] = $item['plain'];
        }

        $text = trim(implode("\n", $plain));
        if ($text === '' || preg_match('/\A[\s\p{Z}]*\z/u', $text)) {
            $this->invalid('Isi tidak boleh kosong.');
        }
        return ['plain' => $text, 'blocks' => $blocks, 'media_ids' => array_values(array_unique($mediaIds))];
    }

    public function literal(string $text): HtmlString
    {
        return new HtmlString('<p class="whitespace-pre-wrap">'.$this->escape($text).'</p>');
    }

    public function render(string $source, Closure $mediaUrl): HtmlString
    {
        $html = '';
        foreach ($this->parse($source)['blocks'] as $block) {
            switch ($block['type']) {
                case 'p':
                    $html .= '<p class="whitespace-pre-wrap">'.$block['html'].'</p>';
                    break;
                case 'ul':
                case 'ol':
                    $tag = $block['type'];
                    $class = $tag === 'ul' ? 'list-disc' : 'list-decimal';
                    $html .= "<$tag class=\"$class pl-6\">";
                    foreach ($block['items'] as $item) { $html .= '<li>'.$item.'</li>'; }
                    $html .= "</$tag>";
                    break;
                case 'table':
                    $html .= '<div class="overflow-x-auto"><table class="cbt-rich-table">';
                    foreach ($block['rows'] as $i => $row) {
                        if ($i === 0) { $html .= '<thead>'; }
                        if ($i === 1) { $html .= '</thead><tbody>'; }
                        $html .= '<tr>';
                        $tag = $i === 0 ? 'th' : 'td';
                        foreach ($row as $cell) { $html .= "<$tag>".$cell."</$tag>"; }
                        $html .= '</tr>';
                    }
                    $html .= '</tbody></table></div>';
                    break;
                case 'math':
                    $html .= '<div class="overflow-x-auto" data-cbt-math>'
                        .$this->escape($block['tex']).'</div>';
                    break;
                case 'image':
                    // The caller constructs an authenticated application route; never use author-provided URLs.
                    $url = $this->escape($mediaUrl($block['id']));
                    $alt = $this->escape($block['alt']);
                    $html .= '<figure><img class="max-w-full h-auto rounded-lg" loading="lazy" src="'
                        .$url.'" alt="'.$alt.'"><figcaption class="cbt-muted text-xs">'.$alt.'</figcaption></figure>';
                    break;
            }
        }
        return new HtmlString($html);
    }
}