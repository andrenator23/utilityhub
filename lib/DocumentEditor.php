<?php
/**
 * ConvertKit - Document Editor Converter
 * 
 * Handles saving document editor content in multiple formats:
 * HTML, TXT, PDF, DOC, DOCX
 * 
 * Extends Converter base class.
 */

class DocumentEditor extends Converter
{
    public function __construct()
    {
        parent::__construct('document_editor');
    }

    public function getAllowedMimeTypes(): array
    {
        return []; // No file upload validation needed
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $html = $options['html'] ?? '';
        $format = $options['format'] ?? 'html';
        $title = $options['title'] ?? 'Untitled Document';

        if (empty(trim($html))) {
            return ['success' => false, 'error' => 'Document is empty. Please type something before saving.'];
        }

        try {
            switch ($format) {
                case 'html':
                    return $this->saveAsHtml($html, $title);
                case 'txt':
                    return $this->saveAsTxt($html, $title);
                case 'pdf':
                    return $this->saveAsPdf($html, $title);
                case 'doc':
                case 'docx':
                    return $this->saveAsDoc($html, $title, $format);
                default:
                    return ['success' => false, 'error' => "Unsupported format: {$format}"];
            }
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion('', '', 0, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Save as HTML.
     */
    private function saveAsHtml(string $html, string $title): array
    {
        $fullHtml = '<!DOCTYPE html>' . "\n";
        $fullHtml .= '<html lang="en">' . "\n";
        $fullHtml .= '<head>' . "\n";
        $fullHtml .= '<meta charset="UTF-8">' . "\n";
        $fullHtml .= '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
        $fullHtml .= '<title>' . htmlspecialchars($title) . '</title>' . "\n";
        $fullHtml .= '<style>' . "\n";
        $fullHtml .= 'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; ';
        $fullHtml .= 'max-width: 800px; margin: 0 auto; padding: 2rem; line-height: 1.6; color: #1f2937; }' . "\n";
        $fullHtml .= 'h1, h2, h3 { margin-top: 1.5em; margin-bottom: 0.5em; }' . "\n";
        $fullHtml .= 'p { margin-bottom: 1em; }' . "\n";
        $fullHtml .= 'ul, ol { margin-bottom: 1em; padding-left: 2em; }' . "\n";
        $fullHtml .= 'blockquote { border-left: 4px solid #d1d5db; margin: 1em 0; padding: 0.5em 1em; color: #6b7280; }' . "\n";
        $fullHtml .= '</style>' . "\n";
        $fullHtml .= '</head>' . "\n";
        $fullHtml .= '<body>' . "\n";
        $fullHtml .= $html . "\n";
        $fullHtml .= '</body>' . "\n";
        $fullHtml .= '</html>' . "\n";

        return $this->writeOutput($fullHtml, 'html', strlen($fullHtml), $title);
    }

    /**
     * Save as plain text.
     */
    private function saveAsTxt(string $html, string $title): array
    {
        // Convert some HTML elements to text equivalents
        $text = $html;

        // Replace <br> with newlines
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
        // Replace </p> with double newlines
        $text = preg_replace('/<\/p>/i', "\n\n", $text);
        // Replace </h1-3> with double newlines
        $text = preg_replace('/<\/h[1-6]>/i', "\n\n", $text);
        // Replace </li> with newlines
        $text = preg_replace('/<\/li>/i', "\n", $text);
        // Replace <li> with bullet
        $text = preg_replace('/<li[^>]*>/i', "  • ", $text);
        // Replace <hr> with separator
        $text = preg_replace('/<hr[^>]*>/i', "\n" . str_repeat('─', 50) . "\n", $text);
        // Strip remaining tags
        $text = strip_tags($text);
        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        // Clean up excessive whitespace
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        $text = trim($text);

        return $this->writeOutput($text, 'txt', strlen($text), $title);
    }

    /**
     * Save as PDF using custom PHP PDF generator or wkhtmltopdf.
     */
    private function saveAsPdf(string $html, string $title): array
    {
        // Try wkhtmltopdf first if available
        if (self::isToolAvailable('wkhtmltopdf')) {
            $tempHtml = tempnam(sys_get_temp_dir(), 'ck_doc_') . '.html';
            $fullHtml = $this->buildFullHtml($html, $title);
            file_put_contents($tempHtml, $fullHtml);

            $outputFilename = $this->generateOutputFilename(
                $this->sanitizeFilename($title),
                'pdf'
            );
            $outputPath = $this->outputDir . '/' . $outputFilename;

            $cmd = sprintf(
                'wkhtmltopdf --encoding UTF-8 --page-size A4 --margin-top 15mm --margin-bottom 15mm --margin-left 15mm --margin-right 15mm %s %s 2>&1',
                escapeshellarg($tempHtml),
                escapeshellarg($outputPath)
            );

            $output = shell_exec($cmd);
            unlink($tempHtml);

            if (file_exists($outputPath) && filesize($outputPath) > 0) {
                $outputSize = filesize($outputPath);
                $this->logConversion('', $outputPath, strlen($html), $outputSize, 'success');
                return [
                    'success' => true,
                    'output_file' => $outputFilename,
                    'output_size' => $outputSize,
                    'input_size' => strlen($html),
                ];
            }
        }

        // Fallback: use custom PHP PDF generator
        $pdf = new DocumentPdfGenerator();
        $pdf->setTitle($title);
        $pdf->addHtml($html);
        $pdfContent = $pdf->output();

        return $this->writeOutput($pdfContent, 'pdf', strlen($pdfContent), $title);
    }

    /**
     * Save as DOC/DOCX via LibreOffice.
     */
    private function saveAsDoc(string $html, string $title, string $format): array
    {
        $libreOfficeBin = null;
        if (self::isToolAvailable('libreoffice')) {
            $libreOfficeBin = 'libreoffice';
        } elseif (self::isToolAvailable('soffice')) {
            $libreOfficeBin = 'soffice';
        }

        if (!$libreOfficeBin) {
            return [
                'success' => false,
                'error' => 'LibreOffice is not available. Please install it: sudo apt-get install libreoffice'
            ];
        }

        $tempHtml = tempnam(sys_get_temp_dir(), 'ck_doc_') . '.html';
        $fullHtml = $this->buildFullHtml($html, $title);
        file_put_contents($tempHtml, $fullHtml);

        $outputFilename = $this->generateOutputFilename(
            $this->sanitizeFilename($title),
            $format
        );
        $outputPath = $this->outputDir . '/' . $outputFilename;

        try {
            $filter = $format === 'docx' ? 'MS Word 2007 XML' : 'MS Word 97';
            $convertTo = $format === 'docx' ? 'docx:"MS Word 2007 XML"' : 'doc:"MS Word 97"';

            $cmd = sprintf(
                'HOME=%s %s --headless --convert-to %s --outdir %s %s 2>&1',
                escapeshellarg(sys_get_temp_dir()),
                escapeshellarg($libreOfficeBin),
                escapeshellarg($convertTo),
                escapeshellarg($this->outputDir),
                escapeshellarg($tempHtml)
            );

            $output = shell_exec($cmd);
            unlink($tempHtml);

            // LibreOffice names the output based on input filename
            $expectedOutput = $this->outputDir . '/' . pathinfo(basename($tempHtml), PATHINFO_FILENAME) . '.' . $format;
            if (file_exists($expectedOutput)) {
                rename($expectedOutput, $outputPath);
            }

            if (!file_exists($outputPath) || filesize($outputPath) === 0) {
                throw new \RuntimeException(
                    'LibreOffice conversion failed. Output: ' . htmlspecialchars(substr($output ?? '', 0, 300))
                );
            }

            $outputSize = filesize($outputPath);
            $this->logConversion('', $outputPath, strlen($html), $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => strlen($html),
            ];
        } catch (\Exception $e) {
            if (file_exists($tempHtml)) unlink($tempHtml);
            throw $e;
        }
    }

    /**
     * Build a full HTML document from content HTML.
     */
    private function buildFullHtml(string $html, string $title): string
    {
        $fullHtml = '<!DOCTYPE html>' . "\n";
        $fullHtml .= '<html lang="en">' . "\n";
        $fullHtml .= '<head>' . "\n";
        $fullHtml .= '<meta charset="UTF-8">' . "\n";
        $fullHtml .= '<title>' . htmlspecialchars($title) . '</title>' . "\n";
        $fullHtml .= '<style>' . "\n";
        $fullHtml .= 'body { font-family: "Times New Roman", Times, serif; ';
        $fullHtml .= 'max-width: 800px; margin: 0 auto; padding: 2rem; line-height: 1.6; color: #000; }' . "\n";
        $fullHtml .= 'h1 { font-size: 24pt; font-weight: bold; margin-top: 24pt; margin-bottom: 12pt; }' . "\n";
        $fullHtml .= 'h2 { font-size: 18pt; font-weight: bold; margin-top: 18pt; margin-bottom: 10pt; }' . "\n";
        $fullHtml .= 'h3 { font-size: 14pt; font-weight: bold; margin-top: 14pt; margin-bottom: 8pt; }' . "\n";
        $fullHtml .= 'p { margin-bottom: 1em; }' . "\n";
        $fullHtml .= 'ul, ol { margin-bottom: 1em; padding-left: 2em; }' . "\n";
        $fullHtml .= 'li { margin-bottom: 0.25em; }' . "\n";
        $fullHtml .= '</style>' . "\n";
        $fullHtml .= '</head>' . "\n";
        $fullHtml .= '<body>' . "\n";
        $fullHtml .= $html . "\n";
        $fullHtml .= '</body>' . "\n";
        $fullHtml .= '</html>' . "\n";
        return $fullHtml;
    }

    /**
     * Write output file and return result.
     */
    private function writeOutput(string $content, string $ext, int $size, string $title): array
    {
        $outputFilename = $this->generateOutputFilename(
            $this->sanitizeFilename($title),
            $ext
        );
        $outputPath = $this->outputDir . '/' . $outputFilename;
        file_put_contents($outputPath, $content);

        $outputSize = filesize($outputPath);
        $this->logConversion('', $outputPath, strlen($content), $outputSize, 'success');

        return [
            'success' => true,
            'output_file' => $outputFilename,
            'output_size' => $outputSize,
            'input_size' => strlen($content),
            'format' => strtoupper($ext),
        ];
    }
}

/**
 * Pure PHP PDF Generator for formatted documents.
 * No external libraries — writes raw PDF bytes.
 */
class DocumentPdfGenerator
{
    private string $title = 'Document';
    private array $pages = [];
    private string $currentPage = '';
    private float $y = 40; // Current Y position in points
    private float $leftMargin = 40;
    private float $rightMargin = 40;
    private float $topMargin = 40;
    private float $bottomMargin = 40;
    private float $pageWidth = 595; // A4 width in points
    private float $pageHeight = 842; // A4 height in points
    private float $contentWidth;

    public function __construct()
    {
        $this->contentWidth = $this->pageWidth - $this->leftMargin - $this->rightMargin;
        $this->newPage();
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    /**
     * Add HTML content to the PDF.
     * Parses simple HTML tags and converts to PDF commands.
     */
    public function addHtml(string $html): void
    {
        // Clean up HTML
        $html = trim($html);
        if (empty($html)) return;

        // Parse block-level elements
        // Split by block-level tags
        $blocks = preg_split('/(<\/?(?:p|div|h[1-6]|ul|ol|li|blockquote|hr|table|tr|td|th)[^>]*>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        
        $inList = false;
        $listType = '';
        $listCounter = 0;

        foreach ($blocks as $block) {
            $block = trim($block);
            if (empty($block)) continue;

            // Check for opening list tags
            if (preg_match('/^<ul[^>]*>$/i', $block)) {
                $inList = true;
                $listType = 'ul';
                $listCounter = 0;
                continue;
            }
            if (preg_match('/^<ol[^>]*>$/i', $block)) {
                $inList = true;
                $listType = 'ol';
                $listCounter = 0;
                continue;
            }
            if (preg_match('/^<\/ul>$/i', $block) || preg_match('/^<\/ol>$/i', $block)) {
                $inList = false;
                $this->addLineBreak(4);
                continue;
            }

            // Check for heading tags
            if (preg_match('/^<h([1-6])[^>]*>(.*)<\/h\1>$/i', $block, $m)) {
                $level = (int)$m[1];
                $text = $this->stripInlineTags($m[2]);
                $sizes = [24, 18, 14, 12, 11, 10];
                $size = $sizes[($level - 1)] ?? 12;
                $this->addLineBreak(8);
                $this->addText($text, $size, true, 'left');
                $this->addLineBreak(4);
                continue;
            }

            // Check for paragraph tags
            if (preg_match('/^<p[^>]*>(.*)<\/p>$/i', $block, $m)) {
                $this->addFormattedText($m[1]);
                $this->addLineBreak(6);
                continue;
            }

            // Check for list items
            if (preg_match('/^<li[^>]*>(.*)<\/li>$/i', $block, $m)) {
                $listCounter++;
                $prefix = $listType === 'ol' ? "{$listCounter}. " : "• ";
                $text = $this->stripInlineTags($m[1]);
                
                // Indent for lists
                $this->x = $this->leftMargin + 15;
                $this->addText($prefix . $text, 11, false, 'left');
                $this->addLineBreak(3);
                $this->x = $this->leftMargin;
                continue;
            }

            // Check for horizontal rule
            if (preg_match('/^<hr[^>]*>$/i', $block)) {
                $this->addLineBreak(6);
                $y = $this->y;
                $this->addToPage("1 0 0 RG\n");
                $this->addToPage(sprintf("%.2f %.2f m %.2f %.2f l S\n", 
                    $this->leftMargin, $y, 
                    $this->pageWidth - $this->rightMargin, $y));
                $this->addLineBreak(10);
                continue;
            }

            // Plain text (non-tagged content between blocks)
            $text = trim(strip_tags($block));
            if (!empty($text)) {
                $this->addFormattedText($text);
                $this->addLineBreak(6);
            }
        }
    }

    private float $x = 0;

    /**
     * Add formatted text (with inline bold/italic).
     */
    private function addFormattedText(string $html): void
    {
        // Strip outer tags if any
        $html = strip_tags($html, '<b><strong><i><em><u><s><del><span><a><br>');
        
        // Replace <br> with line break
        $parts = preg_split('/(<br\s*\/?>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $part) {
            if (preg_match('/^<br/i', $part)) {
                $this->addLineBreak(6);
                continue;
            }
            $this->addInlineHtml($part);
        }
    }

    /**
     * Add inline-formatted HTML (bold, italic, underline).
     */
    private function addInlineHtml(string $html): void
    {
        // Process inline tags recursively
        $text = strip_tags($html, '<b><strong><i><em><u><s><del><span><a>');
        
        // Split by inline tags
        $parts = preg_split('/(<(?:b|strong|i|em|u|s|del|span|a)[^>]*>.*?<\/(?:b|strong|i|em|u|s|del|span|a)>)/i', 
            $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        foreach ($parts as $part) {
            $part = trim($part);
            if (empty($part)) continue;

            $isBold = (bool)preg_match('/^<(b|strong)/i', $part);
            $isItalic = (bool)preg_match('/^<(i|em)/i', $part);
            $isUnderline = (bool)preg_match('/^<u>/i', $part);
            $isStrikethrough = (bool)preg_match('/^<(s|del)/i', $part);

            // Strip the tag to get text
            $innerText = trim(strip_tags($part));

            if (!empty($innerText)) {
                $this->addText($innerText, 11, $isBold, 'left', $isItalic, $isUnderline);
            }
        }
    }

    /**
     * Add text to the current page, handling word wrap.
     */
    private function addText(string $text, float $size, bool $bold = false, string $align = 'left', bool $italic = false, bool $underline = false): void
    {
        // Use a rough width calculation (avg char width ≈ size * 0.6)
        $charWidth = $size * 0.6;
        $lineHeight = $size * 1.4;
        $maxChars = (int)($this->contentWidth / $charWidth);

        // Word wrap
        $words = explode(' ', $text);
        $line = '';
        $firstWord = true;

        foreach ($words as $word) {
            $testLine = $firstWord ? $word : $line . ' ' . $word;
            if (mb_strlen($testLine) > $maxChars && !$firstWord) {
                // Output current line
                $this->writeTextLine($line, $size, $bold, $align, $italic, $underline);
                $this->y += $lineHeight;
                $line = $word;
                $firstWord = false;

                // Check for page break
                $this->checkPageBreak($lineHeight);
            } else {
                $line = $testLine;
                $firstWord = false;
            }
        }

        // Output remaining text
        if (!empty($line)) {
            $this->writeTextLine($line, $size, $bold, $align, $italic, $underline);
            $this->y += $lineHeight;
            $this->checkPageBreak(0);
        }
    }

    /**
     * Write a text line to the PDF page stream.
     */
    private function writeTextLine(string $text, float $size, bool $bold, string $align, bool $italic, bool $underline): void
    {
        $fontName = $bold ? 'F1' : 'F2';
        $fontStyle = $italic ? ($bold ? '/F3' : '/F4') : $fontName;
        $fontStyle = '/F1'; // Use base font for simplicity, bold handled differently
        
        $x = $this->leftMargin;
        $y = $this->y;
        
        // Escape special PDF characters
        $escapedText = $this->escapePdfString($text);

        $this->addToPage("BT\n");
        $this->addToPage("/F1 {$size} Tf\n");
        $this->addToPage(sprintf("%.2f %.2f Td\n", $x, $y));
        $this->addToPage("({$escapedText}) Tj\n");
        $this->addToPage("ET\n");
    }

    /**
     * Add a line break.
     */
    private function addLineBreak(float $space): void
    {
        $this->y += $space;
        $this->checkPageBreak(0);
    }

    /**
     * Check if we need a page break.
     */
    private function checkPageBreak(float $additionalSpace): void
    {
        if ($this->y > $this->pageHeight - $this->bottomMargin) {
            $this->newPage();
        }
    }

    /**
     * Start a new page.
     */
    private function newPage(): void
    {
        if (!empty($this->currentPage)) {
            $this->pages[] = $this->currentPage;
        }
        $this->currentPage = '';
        $this->y = $this->topMargin;
        $this->x = $this->leftMargin;
    }

    /**
     * Add content to the current page stream.
     */
    private function addToPage(string $content): void
    {
        $this->currentPage .= $content;
    }

    /**
     * Strip inline HTML tags, returning plain text.
     */
    private function stripInlineTags(string $html): string
    {
        return trim(strip_tags($html));
    }

    /**
     * Escape special characters for PDF string.
     */
    private function escapePdfString(string $text): string
    {
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace('(', '\\(', $text);
        $text = str_replace(')', '\\)', $text);
        // Remove non-printable characters
        $text = preg_replace('/[^\x20-\x7E\x0A\x0D\t\x80-\xFF]/', '', $text);
        return $text;
    }

    /**
     * Generate the final PDF output as a string.
     */
    public function output(): string
    {
        // Flush last page
        if (!empty($this->currentPage)) {
            $this->pages[] = $this->currentPage;
        }

        if (empty($this->pages)) {
            $this->pages[] = '';
        }

        $pageCount = count($this->pages);

        // Build PDF structure
        $pdf = "%PDF-1.4\n";
        $objects = [];
        $objectNum = 0;

        // Object 1: Catalog
        $objectNum++;
        $catalogNum = $objectNum;
        $objects[$catalogNum] = "<</Type /Catalog /Pages 2 0 R>>";

        // Object 2: Pages
        $objectNum++;
        $pagesNum = $objectNum;
        $pageRefs = '';
        $pageNums = [];
        for ($i = 0; $i < $pageCount; $i++) {
            $pageNums[] = ++$objectNum;
            $pageRefs .= "{$pageNums[$i]} 0 R ";
        }
        $objects[$pagesNum] = "<</Type /Pages /Kids [{$pageRefs}] /Count {$pageCount}>>";

        // Font objects
        $fontObjNum = ++$objectNum;
        $objects[$fontObjNum] = "<</Type /Font /Subtype /Type1 /BaseFont /Helvetica>>";

        // Page content objects
        $contentNums = [];
        foreach ($this->pages as $idx => $pageContent) {
            $contentObjNum = ++$objectNum;
            $contentNums[] = $contentObjNum;

            if (empty($pageContent)) {
                $pageContent = "BT\n/F1 11 Tf\n40 800 Td\n(Empty) Tj\nET\n";
            }

            $compressed = gzcompress($pageContent);
            $objects[$contentObjNum] = "<<
/Length " . strlen($compressed) . "
/Filter /FlateDecode
>>
stream
{$compressed}
endstream";

            // Page object
            $pageObjNum = $pageNums[$idx];
            $objects[$pageObjNum] = "<<
/Type /Page
/Parent {$pagesNum} 0 R
/MediaBox [0 0 {$this->pageWidth} {$this->pageHeight}]
/Contents {$contentObjNum} 0 R
/Resources <</Font <</F1 {$fontObjNum} 0 R>>>> >>";
        }

        // Write all objects
        $body = '';
        $offsets = [];
        foreach ($objects as $num => $def) {
            $offsets[$num] = strlen($pdf) + strlen($body);
            $body .= "{$num} 0 obj\n{$def}\nendobj\n";
        }
        $pdf .= $body;

        // Cross-reference table
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n";
        $pdf .= "0 " . ($objectNum + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $objectNum; $i++) {
            $offset = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n";
        $pdf .= "<</Size " . ($objectNum + 1) . " /Root {$catalogNum} 0 R>>\n";
        $pdf .= "startxref\n";
        $pdf .= $xrefOffset . "\n";
        $pdf .= "%%EOF\n";

        return $pdf;
    }
}