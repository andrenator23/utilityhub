<?php
/**
 * ConvertKit - PDF Compressor
 * 
 * Reduce PDF file size using Ghostscript (pdfwrite device).
 * Provides quality levels: low (max compression), medium, high (minimal compression).
 */

class PdfCompress extends Converter
{
    public function __construct()
    {
        parent::__construct('pdf_compress');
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

        $quality = $options['quality'] ?? 'medium';
        $allowedQualities = ['low', 'medium', 'high'];
        if (!in_array($quality, $allowedQualities)) {
            $quality = 'medium';
        }

        if (!self::isToolAvailable('gs')) {
            return [
                'success' => false,
                'error' => 'Ghostscript (gs) is not available. Please install it: sudo apt-get install ghostscript'
            ];
        }

        $outputFilename = $this->generateOutputFilename(
            pathinfo($inputName, PATHINFO_FILENAME) . '_compressed',
            'pdf'
        );
        $outputPath = $this->outputDir . '/' . $outputFilename;

        try {
            // PDF quality presets for Ghostscript's pdfwrite device
            $qualityPresets = [
                'low' => '/screen',    // 72 dpi, low quality, smallest file
                'medium' => '/ebook',   // 150 dpi, medium quality
                'high' => '/printer',   // 300 dpi, high quality
            ];

            $preset = $qualityPresets[$quality] ?? '/ebook';

            $cmd = sprintf(
                'gs -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=%s -sOutputFile=%s %s 2>&1',
                escapeshellarg($preset),
                escapeshellarg($outputPath),
                escapeshellarg($inputPath)
            );

            $output = shell_exec($cmd);

            if (!file_exists($outputPath) || filesize($outputPath) === 0) {
                throw new \RuntimeException(
                    'PDF compression failed. Ghostscript output: ' . htmlspecialchars(substr($output ?? '', 0, 300))
                );
            }

            $outputSize = filesize($outputPath);

            // If compressed file is larger than original, keep original (Ghostscript can sometimes inflate)
            if ($outputSize > $inputSize) {
                // Delete the larger file and indicate minimal compression achieved
                unlink($outputPath);
                
                // Create a copy of the input as the output
                copy($inputPath, $outputPath);
                $outputSize = filesize($outputPath);
            }

            $savingsPercent = $inputSize > 0 ? round((1 - $outputSize / $inputSize) * 100, 1) : 0;

            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
                'compression' => $quality,
                'savings_percent' => $savingsPercent,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, $outputPath, $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }
}