<?php
/**
 * ConvertKit - Markdown to HTML Converter
 * 
 * Convert Markdown text to rendered HTML.
 * Uses a self-contained PHP Markdown parser — no external libraries.
 */

class MarkdownHtml extends Converter
{
    public function __construct()
    {
        parent::__construct('markdown_html');
    }

    public function getAllowedMimeTypes(): array
    {
        return [
            'text/plain',
            'text/markdown',
            'text/x-markdown',
            'application/octet-stream',
        ];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $textInput = $options['text_input'] ?? '';
        $inputPath = '';
        $inputSize = 0;
        $inputName = 'input';

        if (!empty($file['tmp_name']) && $file['error'] === UPLOAD_ERR_OK) {
            $inputPath = $file['tmp_name'];
            $inputSize = $file['size'];
            $inputName = $file['name'];
        } elseif (!empty($textInput)) {
            $inputPath = tempnam(sys_get_temp_dir(), 'ck_md_');
            file_put_contents($inputPath, $textInput);
            $inputSize = strlen($textInput);
            $inputName = 'pasted_input.md';
        } else {
            return ['success' => false, 'error' => 'No input provided. Please enter Markdown text or upload a file.'];
        }

        try {
            $markdown = file_get_contents($inputPath);
            if ($markdown === false) {
                throw new \RuntimeException('Failed to read input.');
            }

            $html = $this->markdownToHtml($markdown);

            // Create a complete standalone HTML document
            $fullHtml = '<!DOCTYPE html>' . "\n";
            $fullHtml .= '<html lang="en">' . "\n";
            $fullHtml .= '<head>' . "\n";
            $fullHtml .= '<meta charset="UTF-8">' . "\n";
            $fullHtml .= '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
            $fullHtml .= '<title>Converted Markdown</title>' . "\n";
            $fullHtml .= '<style>' . "\n";
            $fullHtml .= 'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; ';
            $fullHtml .= 'max-width: 800px; margin: 0 auto; padding: 2rem; line-height: 1.6; color: #1f2937; }' . "\n";
            $fullHtml .= 'pre { background: #f3f4f6; padding: 1rem; border-radius: 6px; overflow-x: auto; }' . "\n";
            $fullHtml .= 'code { background: #f3f4f6; padding: 0.2em 0.4em; border-radius: 3px; font-size: 0.875em; }' . "\n";
            $fullHtml .= 'pre code { background: none; padding: 0; }' . "\n";
            $fullHtml .= 'table { border-collapse: collapse; width: 100%; }' . "\n";
            $fullHtml .= 'th, td { border: 1px solid #d1d5db; padding: 0.5rem; text-align: left; }' . "\n";
            $fullHtml .= 'th { background: #f3f4f6; }' . "\n";
            $fullHtml .= 'blockquote { border-left: 4px solid #d1d5db; margin: 0; padding: 0.5rem 1rem; color: #6b7280; }' . "\n";
            $fullHtml .= 'img { max-width: 100%; }' . "\n";
            $fullHtml .= '</style>' . "\n";
            $fullHtml .= '</head>' . "\n";
            $fullHtml .= '<body>' . "\n";
            $fullHtml .= $html . "\n";
            $fullHtml .= '</body>' . "\n";
            $fullHtml .= '</html>' . "\n";

            $outputFilename = $this->generateOutputFilename(
                pathinfo($inputName, PATHINFO_FILENAME) . '_converted',
                'html'
            );
            $outputPath = $this->outputDir . '/' . $outputFilename;
            file_put_contents($outputPath, $fullHtml);

            $outputSize = filesize($outputPath);

            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
                'html' => $html,
                'full_html' => $fullHtml,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Convert Markdown text to HTML.
     * Self-contained parser supporting common Markdown syntax.
     */
    private function markdownToHtml(string $markdown): string
    {
        $html = $markdown;

        // Normalize line endings
        $html = str_replace(["\r\n", "\r"], "\n", $html);

        // Split into blocks
        $blocks = explode("\n\n", $html);
        $parsedBlocks = [];

        foreach ($blocks as $block) {
            $block = trim($block);
            if (empty($block)) continue;

            $parsed = $this->parseBlock($block);
            $parsedBlocks[] = $parsed;
        }

        return implode("\n", $parsedBlocks);
    }

    /**
     * Parse a Markdown block element.
     */
    private function parseBlock(string $block): string
    {
        // Code block (fenced)
        if (preg_match('/^```(\\w*)\\n(.*?)```/s', $block, $m)) {
            $code = htmlspecialchars($m[2]);
            $lang = htmlspecialchars($m[1]);
            $class = $lang ? ' class="language-' . $lang . '"' : '';
            return "<pre><code{$class}>{$code}</code></pre>";
        }

        // Indented code block (4 spaces or 1 tab)
        if (preg_match('/^( {4}|\\t)/m', $block)) {
            $lines = explode("\n", $block);
            $code = '';
            foreach ($lines as $line) {
                $code .= substr($line, 4) . "\n";
            }
            return '<pre><code>' . htmlspecialchars($code) . '</code></pre>';
        }

        // HTML comments
        $block = preg_replace('/<!--.*?-->/s', '', $block);

        // Headings
        if (preg_match('/^(#{1,6})\s+(.+)$/m', $block, $m)) {
            $level = strlen($m[1]);
            $text = $this->parseInline($m[2]);
            return "<h{$level}>{$text}</h{$level}>";
        }

        // Horizontal rule
        if (preg_match('/^[-*_]{3,}$/', trim($block))) {
            return '<hr>';
        }

        // Blockquotes
        if (preg_match('/^>/m', $block)) {
            $lines = explode("\n", $block);
            $content = '';
            foreach ($lines as $line) {
                $content .= preg_replace('/^>\s?/', '', $line) . "\n";
            }
            $content = $this->markdownToHtml(trim($content));
            return '<blockquote>' . $content . '</blockquote>';
        }

        // Unordered list
        if (preg_match('/^[-*+]\s+/m', $block)) {
            return $this->parseList($block, 'ul');
        }

        // Ordered list
        if (preg_match('/^\d+\.\s+/m', $block)) {
            return $this->parseList($block, 'ol');
        }

        // Tables (simple pipe-based)
        if (preg_match('/^\\|.+/m', $block) && substr_count($block, "\n") >= 1) {
            $tableHtml = $this->parseTable($block);
            if ($tableHtml !== null) {
                return $tableHtml;
            }
        }

        // Paragraph
        return '<p>' . $this->parseInline($block) . '</p>';
    }

    /**
     * Parse inline Markdown elements.
     */
    private function parseInline(string $text): string
    {
        // Images (before links)
        $text = preg_replace_callback('/!\\[([^\\]]*)\\]\\(([^)]+)\\)/', function ($m) {
            $alt = htmlspecialchars($m[1]);
            $src = htmlspecialchars($m[2]);
            return "<img src=\"{$src}\" alt=\"{$alt}\">";
        }, $text);

        // Links
        $text = preg_replace_callback('/\\[([^\\]]+)\\]\\(([^)]+)\\)/', function ($m) {
            $text = htmlspecialchars($m[1]);
            $url = htmlspecialchars($m[2]);
            return "<a href=\"{$url}\">{$text}</a>";
        }, $text);

        // Bold and italic
        $text = preg_replace('/\\*\\*\\*(.+?)\\*\\*\\*/', '<strong><em>$1</em></strong>', $text);
        $text = preg_replace('/\\*\\*(.+?)\\*\\*/', '<strong>$1</strong>', $text);
        $text = preg_replace('/\\*(.+?)\\*/', '<em>$1</em>', $text);
        $text = preg_replace('/___(.+?)___/', '<strong><em>$1</em></strong>', $text);
        $text = preg_replace('/__(.+?)__/', '<strong>$1</strong>', $text);
        $text = preg_replace('/_(.+?)_/', '<em>$1</em>', $text);

        // Inline code
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) {
            return '<code>' . htmlspecialchars($m[1]) . '</code>';
        }, $text);

        // Strikethrough
        $text = preg_replace('/~~(.+?)~~/', '<del>$1</del>', $text);

        // Line breaks (two spaces at end of line)
        $text = preg_replace('/  \n/', '<br>', $text);

        // Escape HTML entities (but preserve our tags)
        // This is done in a more measured way — encode everything then decode our own tags
        $text = htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8', false);
        $text = preg_replace('/&lt;em&gt;(.*?)&lt;\\/em&gt;/s', '<em>$1</em>', $text);
        $text = preg_replace('/&lt;strong&gt;(.*?)&lt;\\/strong&gt;/s', '<strong>$1</strong>', $text);
        $text = preg_replace('/&lt;strong&gt;&lt;em&gt;(.*?)&lt;\\/em&gt;&lt;\\/strong&gt;/s', '<strong><em>$1</em></strong>', $text);
        $text = preg_replace('/&lt;code&gt;(.*?)&lt;\\/code&gt;/s', '<code>$1</code>', $text);
        $text = preg_replace('/&lt;a\\s+href=&quot;(.*?)&quot;&gt;(.*?)&lt;\\/a&gt;/s', '<a href="$1">$2</a>', $text);
        $text = preg_replace('/&lt;img\\s+src=&quot;(.*?)&quot;\\s+alt=&quot;(.*?)&quot;&gt;/s', '<img src="$1" alt="$2">', $text);
        $text = preg_replace('/&lt;del&gt;(.*?)&lt;\\/del&gt;/s', '<del>$1</del>', $text);
        $text = preg_replace('/&lt;br&gt;/', '<br>', $text);

        return $text;
    }

    /**
     * Parse a list (ordered or unordered).
     */
    private function parseList(string $block, string $type): string
    {
        $lines = explode("\n", $block);
        $html = "<{$type}>\n";
        $inItem = false;
        $itemContent = '';

        foreach ($lines as $line) {
            if (preg_match('/^[-*+]\s+(.*)$/', $line, $m) || preg_match('/^\d+\.\s+(.*)$/', $line, $m)) {
                if ($inItem) {
                    $html .= '  <li>' . $this->parseInline(trim($itemContent)) . '</li>' . "\n";
                }
                $itemContent = $m[1];
                $inItem = true;
            } elseif ($inItem && preg_match('/^\s{2,}(.*)$/', $line, $m)) {
                $itemContent .= "\n" . $m[1];
            } elseif ($inItem) {
                $html .= '  <li>' . $this->parseInline($itemContent) . '</li>' . "\n";
                $itemContent = '';
                $inItem = false;
            }
        }

        if ($inItem) {
            $html .= '  <li>' . $this->parseInline(trim($itemContent)) . '</li>' . "\n";
        }

        $html .= "</{$type}>";
        return $html;
    }

    /**
     * Parse a pipe-based Markdown table.
     */
    private function parseTable(string $block): ?string
    {
        $lines = explode("\n", $block);
        $rows = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            // Skip separator line
            if (preg_match('/^\\|?[-:| ]+\\|?$/', $line)) continue;
            
            $cells = explode('|', trim($line, '|'));
            $cells = array_map('trim', $cells);
            $rows[] = $cells;
        }

        if (count($rows) < 1) return null;

        $html = "<table>\n";

        // Header row
        if (!empty($rows[0])) {
            $html .= "  <thead>\n    <tr>\n";
            foreach ($rows[0] as $cell) {
                $html .= '      <th>' . $this->parseInline($cell) . '</th>' . "\n";
            }
            $html .= "    </tr>\n  </thead>\n";
        }

        // Data rows
        if (count($rows) > 1) {
            $html .= "  <tbody>\n";
            for ($i = 1; $i < count($rows); $i++) {
                $html .= "    <tr>\n";
                foreach ($rows[$i] as $cell) {
                    $html .= '      <td>' . $this->parseInline($cell) . '</td>' . "\n";
                }
                $html .= "    </tr>\n";
            }
            $html .= "  </tbody>\n";
        }

        $html .= "</table>";
        return $html;
    }
}