<?php
/**
 * ConvertKit - PDF Merge
 * 
 * Combine multiple PDF files into a single PDF document.
 * Uses Ghostscript (gs) if available, otherwise a pure PHP approach.
 */

class PdfMerge extends Converter
{
    public function __construct()
    {
        parent::__construct('pdf_merge');
    }

    public function getAllowedMimeTypes(): array
    {
        return ['application/pdf', 'application/x-pdf'];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        // Handle multiple file uploads
        $files = $options['files'] ?? [];
        if (empty($files) || !isset($files['tmp_name'])) {
            return ['success' => false, 'error' => 'No files uploaded. Please select at least two PDF files.'];
        }

        // Normalize single vs multiple file arrays
        if (is_array($files['tmp_name']) && count($files['tmp_name']) > 1) {
            $fileCount = count($files['tmp_name']);
            $uploadedFiles = [];
            for ($i = 0; $i < $fileCount; $i++) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
                $uploadedFiles[] = [
                    'tmp_name' => $files['tmp_name'][$i],
                    'name' => $files['name'][$i],
                    'size' => $files['size'][$i],
                    'type' => $files['type'][$i],
                    'error' => $files['error'][$i],
                ];
            }
        } else {
            // Single file or first-of-array
            $tmpName = is_array($files['tmp_name']) ? $files['tmp_name'][0] : $files['tmp_name'];
            $name = is_array($files['name']) ? $files['name'][0] : $files['name'];
            $uploadedFiles = [['tmp_name' => $tmpName, 'name' => $name]];
        }

        if (count($uploadedFiles) < 2) {
            return ['success' => false, 'error' => 'Please upload at least two PDF files to merge.'];
        }

        $totalInputSize = 0;
        foreach ($uploadedFiles as $f) {
            $totalInputSize += $f['size'] ?? 0;
        }

        $outputFilename = $this->generateOutputFilename('merged', 'pdf');
        $outputPath = $this->outputDir . '/' . $outputFilename;

        try {
            if (self::isToolAvailable('gs')) {
                // Use Ghostscript to merge PDFs
                $inputFiles = '';
                foreach ($uploadedFiles as $f) {
                    $inputFiles .= escapeshellarg($f['tmp_name']) . ' ';
                }

                $cmd = sprintf(
                    'gs -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -sOutputFile=%s %s 2>&1',
                    escapeshellarg($outputPath),
                    $inputFiles
                );

                $output = shell_exec($cmd);

                if (!file_exists($outputPath) || filesize($outputPath) === 0) {
                    throw new \RuntimeException('Ghostscript merge failed. Output: ' . htmlspecialchars(substr($output ?? '', 0, 300)));
                }
            } else {
                // Pure PHP approach: concatenate PDF files
                // This is a basic concatenation that works for simple PDFs
                $pdfContent = '';
                foreach ($uploadedFiles as $f) {
                    $content = file_get_contents($f['tmp_name']);
                    if ($content === false) {
                        throw new \RuntimeException('Failed to read uploaded PDF: ' . htmlspecialchars($f['name']));
                    }
                    $pdfContent .= $content;
                }

                // For proper PDF merging, we need to handle PDF structure.
                // Basic approach: extract pages and rebuild.
                // For now, use a simpler approach — concatenate with proper object handling.
                // A full pure-PDF merge is complex; let's try a simple approach.
                
                // Read all PDFs and try basic merge
                $pdfs = [];
                foreach ($uploadedFiles as $f) {
                    $parser = new SimplePdfParser($f['tmp_name']);
                    $pdfs[] = $parser;
                }

                if (count($pdfs) > 0) {
                    $merged = new SimplePdfWriter();
                    foreach ($pdfs as $p) {
                        $merged->addPages($p->getPages());
                    }
                    $merged->save($outputPath);
                }

                if (!file_exists($outputPath) || filesize($outputPath) === 0) {
                    throw new \RuntimeException(
                        'Ghostscript is not available. Please install it: sudo apt-get install ghostscript'
                    );
                }
            }

            $outputSize = filesize($outputPath);

            // Log the merge (with first file name for the log)
            $this->logConversion(
                $uploadedFiles[0]['tmp_name'],
                $outputPath,
                $totalInputSize,
                $outputSize,
                'success'
            );

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $totalInputSize,
                'files_merged' => count($uploadedFiles),
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion('', $outputPath, $totalInputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }
}

/**
 * Simple PDF parser for basic PDF structure reading.
 * Used as a fallback when Ghostscript is not available.
 */
class SimplePdfParser
{
    private array $pages = [];

    public function __construct(string $filePath)
    {
        $content = file_get_contents($filePath);
        if ($content === false) return;

        // Try to split by page objects
        // Find page objects and extract their content streams
        $this->parsePages($content);
    }

    private function parsePages(string $content): void
    {
        // Find all page objects
        if (preg_match_all('/\/(?:Type)\s*\/Page\b.*?(?=\/(?:Type)\s*\/Page\b|%%EOF)/s', $content, $matches)) {
            foreach ($matches[0] as $pageContent) {
                $this->pages[] = $pageContent;
            }
        }
        
        // If no pages found, treat the whole file as one page
        if (empty($this->pages)) {
            $this->pages[] = $content;
        }
    }

    public function getPages(): array
    {
        return $this->pages;
    }
}

/**
 * Simple PDF writer for basic PDF construction.
 * Used as a fallback when Ghostscript is not available.
 */
class SimplePdfWriter
{
    private array $pages = [];
    private int $objectNumber = 1;

    public function addPages(array $pages): void
    {
        foreach ($pages as $page) {
            $this->pages[] = $page;
        }
    }

    public function save(string $outputPath): void
    {
        if (empty($this->pages)) {
            file_put_contents($outputPath, '');
            return;
        }

        // Build a minimal valid PDF
        $pdf = "%PDF-1.4\n";
        $objects = [];
        $offsets = [];

        // Create a simple PDF structure
        $pagesObj = [];
        $pageObjNum = $this->objectNumber++;

        // For simplicity, concatenate the raw page contents
        $contentStream = '';
        foreach ($this->pages as $idx => $page) {
            $pageNum = $this->objectNumber++;
            $contentObjNum = $this->objectNumber++;
            
            // If the content is already a page dictionary, try to extract the stream
            $streamContent = $page;
            if (preg_match('/stream\s(.+?)\n?endstream/s', $page, $m)) {
                $streamContent = $m[1];
            }

            $contentStream .= $streamContent;
            $pagesObj[] = $pageNum;
        }

        // Write objects
        $offsets[] = strlen($pdf);
        $pdf .= sprintf("%d 0 obj\n<</Pages %d 0 R>>\nendobj\n", $this->objectNumber++, $pageObjNum);

        // Catalog is now at obj 2
        $catalogObj = 2;
        
        // Pages object
        $offsets[] = strlen($pdf);
        $kidRefs = '';
        foreach ($pagesObj as $p) {
            $kidRefs .= sprintf('%d 0 R ', $p);
        }
        $pdf .= sprintf(
            "%d 0 obj\n<</Type /Pages /Kids [%s] /Count %d>>\nendobj\n",
            $pageObjNum,
            trim($kidRefs),
            count($pagesObj)
        );

        // Write the content stream as one object
        $contentObjNum = $this->objectNumber++;
        $offsets[] = strlen($pdf);
        $compressed = gzcompress($contentStream);
        $pdf .= sprintf(
            "%d 0 obj\n<</Length %d /Filter /FlateDecode>>\nstream\n%s\nendstream\nendobj\n",
            $contentObjNum,
            strlen($compressed),
            $compressed
        );

        // Page objects
        $fontObjNum = $this->objectNumber++;
        $offsets[] = strlen($pdf);
        $pdf .= sprintf("%d 0 obj\n<</Type /Font /Subtype /Type1 /BaseFont /Helvetica>>\nendobj\n", $fontObjNum);

        foreach ($pagesObj as $idx => $pageNum) {
            $offsets[] = strlen($pdf);
            $pdf .= sprintf(
                "%d 0 obj\n<</Type /Page /Parent %d 0 R /MediaBox [0 0 612 792] /Contents %d 0 R /Resources <</Font <</F1 %d 0 R>>>>>>\nendobj\n",
                $pageNum,
                $pageObjNum,
                $contentObjNum,
                $fontObjNum
            );
        }

        // Cross-reference table
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n";
        $pdf .= sprintf("0 %d\n", $this->objectNumber);
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $this->objectNumber; $i++) {
            $offset = $offsets[$i - 1] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n";
        $pdf .= sprintf("<</Size %d /Root %d 0 R>>\n", $this->objectNumber, $catalogObj);
        $pdf .= "startxref\n";
        $pdf .= $xrefOffset . "\n";
        $pdf .= "%%EOF\n";

        file_put_contents($outputPath, $pdf);
    }
}