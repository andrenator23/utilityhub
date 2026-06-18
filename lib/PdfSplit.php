<?php
/**
 * ConvertKit - PDF Split
 * 
 * Split a PDF file into individual page PDFs.
 * Uses Ghostscript (gs) if available, otherwise a pure PHP approach.
 */

class PdfSplit extends Converter
{
    public function __construct()
    {
        parent::__construct('pdf_split');
    }

    public function getAllowedMimeTypes(): array
    {
        return ['application/pdf', 'application/x-pdf'];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $validation = $this->validateFile($file);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        $inputPath = $file['tmp_name'];
        $inputSize = $file['size'];
        $inputName = $file['name'];

        try {
            $outputFiles = [];

            if (self::isToolAvailable('gs')) {
                // Use Ghostscript to split PDF
                // First, get page count
                $pageCountCmd = sprintf(
                    'gs -dNOPAUSE -dBATCH -dSAFER -q -dNODISPLAY -c "(%s) (r) file runpdfbegin pdfpagecount = quit" 2>&1',
                    escapeshellarg($inputPath)
                );
                $pageCountOutput = shell_exec($pageCountCmd);
                $pageCount = (int) trim($pageCountOutput ?? '');

                if ($pageCount <= 0) {
                    // Try another method
                    $pageCountCmd2 = sprintf(
                        "gs -dNOPAUSE -dBATCH -dSAFER -q -dNODISPLAY -c '(%s) (r) file runpdfbegin pdfpagecount = quit' 2>&1",
                        escapeshellarg($inputPath)
                    );
                    $pageCountOutput2 = shell_exec($pageCountCmd2);
                    $pageCount = (int) trim($pageCountOutput2 ?? '');
                    
                    if ($pageCount <= 0) {
                        // Fallback: count pages using pdfinfo or by reading the PDF
                        if (self::isToolAvailable('pdfinfo')) {
                            $infoCmd = sprintf('pdfinfo %s 2>&1 | grep "^Pages:"', escapeshellarg($inputPath));
                            $infoOutput = shell_exec($infoCmd);
                            if (preg_match('/Pages:\s*(\d+)/', $infoOutput ?? '', $m)) {
                                $pageCount = (int)$m[1];
                            }
                        }
                    }
                }

                if ($pageCount <= 0) {
                    // Determine page count by splitting and counting
                    $pageCount = $this->countPdfPages($inputPath);
                }

                if ($pageCount <= 0) {
                    $pageCount = 1; // At minimum, there's one page
                }

                // Split each page
                for ($i = 1; $i <= $pageCount; $i++) {
                    $outputFilename = $this->generateOutputFilename(
                        pathinfo($inputName, PATHINFO_FILENAME) . '_page_' . $i,
                        'pdf'
                    );
                    $outputPath = $this->outputDir . '/' . $outputFilename;

                    $cmd = sprintf(
                        'gs -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -dFirstPage=%d -dLastPage=%d -sOutputFile=%s -f %s 2>&1',
                        $i,
                        $i,
                        escapeshellarg($outputPath),
                        escapeshellarg($inputPath)
                    );

                    $output = shell_exec($cmd);

                    if (file_exists($outputPath) && filesize($outputPath) > 0) {
                        $outputFiles[] = [
                            'file' => $outputFilename,
                            'size' => filesize($outputPath),
                            'page' => $i,
                        ];
                    }
                }
            } else {
                // Pure PHP fallback — split by detecting page boundaries in PDF
                $content = file_get_contents($inputPath);
                if ($content === false) {
                    throw new \RuntimeException('Failed to read PDF file.');
                }

                // Find page boundaries using "endobj" and page object markers
                $pages = $this->extractPagesFromPdf($content, $inputName);
                
                if (empty($pages)) {
                    throw new \RuntimeException(
                        'Ghostscript is not available. Please install it: sudo apt-get install ghostscript'
                    );
                }

                foreach ($pages as $idx => $pageContent) {
                    $outputFilename = $this->generateOutputFilename(
                        pathinfo($inputName, PATHINFO_FILENAME) . '_page_' . ($idx + 1),
                        'pdf'
                    );
                    $outputPath = $this->outputDir . '/' . $outputFilename;
                    file_put_contents($outputPath, $pageContent);

                    if (file_exists($outputPath) && filesize($outputPath) > 0) {
                        $outputFiles[] = [
                            'file' => $outputFilename,
                            'size' => filesize($outputPath),
                            'page' => $idx + 1,
                        ];
                    }
                }
            }

            if (empty($outputFiles)) {
                throw new \RuntimeException('No pages were extracted from the PDF.');
            }

            $totalOutputSize = array_sum(array_column($outputFiles, 'size'));
            $this->logConversion($inputPath, $outputFiles[0]['file'], $inputSize, $totalOutputSize, 'success');

            return [
                'success' => true,
                'output_files' => $outputFiles,
                'input_size' => $inputSize,
                'total_output_size' => $totalOutputSize,
                'page_count' => count($outputFiles),
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Count pages in a PDF by analyzing its structure.
     */
    private function countPdfPages(string $filePath): int
    {
        $content = file_get_contents($filePath);
        if ($content === false) return 1;

        // Look for /Type /Page entries (not /Pages which is the page tree)
        preg_match_all('/\/Type\s*\/Page\b/s', $content, $matches);
        $count = count($matches[0] ?? []);
        return max($count, 1);
    }

    /**
     * Extract individual pages from PDF content.
     * Basic approach: split by page object boundaries.
     */
    private function extractPagesFromPdf(string $content, string $inputName): array
    {
        $pages = [];
        
        // Find all page objects with their content streams
        // Pattern: find /Type /Page ... stream ... endstream ... endobj
        $pattern = '/\d+\s+\d+\s+obj.*?\/Type\s*\/Page\b.*?endobj/s';
        if (preg_match_all($pattern, $content, $matches)) {
            foreach ($matches[0] as $pageObj) {
                // Wrap each page object as a standalone PDF
                $pagePdf = $this->wrapAsPdf($pageObj, $content);
                if (!empty($pagePdf)) {
                    $pages[] = $pagePdf;
                }
            }
        }

        return $pages;
    }

    /**
     * Wrap a PDF page object in a minimal valid PDF structure.
     */
    private function wrapAsPdf(string $pageContent, string $originalPdf): string
    {
        // Extract the object number from the page definition
        if (!preg_match('/^(\d+)\s+(\d+)\s+obj/', $pageContent, $m)) {
            return '';
        }

        $objNum = $m[1];
        $genNum = $m[2];

        // Build minimal valid PDF with just this page
        $pdf = "%PDF-1.4\n";
        
        // Object 1: Catalog
        $pdf .= "1 0 obj\n<</Type /Catalog /Pages 2 0 R>>\nendobj\n";
        
        // Object 2: Pages
        $pdf .= "2 0 obj\n<</Type /Pages /Kids [3 0 R] /Count 1>>\nendobj\n";
        
        // Extract the content stream from the page
        $streamContent = '';
        if (preg_match('/stream\n(.+?)\nendstream/s', $pageContent, $sm)) {
            $streamContent = $sm[1];
        }

        // Object 3: The page (modified)
        $pageDict = preg_replace('/\/Parent\s+\d+\s+\d+\s+R/', '/Parent 2 0 R', $pageContent);
        $pageDict = preg_replace('/^\d+\s+\d+\s+obj/', '3 0 obj', $pageDict);
        $pdf .= $pageDict . "\n";

        // xref table
        $xrefOffset = strlen($pdf);
        $objectCount = 4; // 1-catalog, 2-pages, 3-page, plus free entry
        $pdf .= "xref\n";
        $pdf .= "0 {$objectCount}\n";
        $pdf .= "0000000000 65535 f \n";
        
        // Object 1 offset
        $pdf .= sprintf("%010d 00000 n \n", strlen("%PDF-1.4\n"));
        
        // Object 2 offset - find the position between obj 1 and obj 2
        $pos1 = strpos($pdf, "1 0 obj");
        $pos2 = strpos($pdf, "2 0 obj");
        $pos3 = strpos($pdf, "3 0 obj");
        
        $offsets = [0, $pos1, $pos2, $pos3];
        sort($offsets);
        for ($i = 1; $i < $objectCount; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n";
        $pdf .= sprintf("<</Size %d /Root 1 0 R>>\n", $objectCount);
        $pdf .= "startxref\n";
        $pdf .= $xrefOffset . "\n";
        $pdf .= "%%EOF\n";

        return $pdf;
    }
}