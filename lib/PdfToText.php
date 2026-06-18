<?php
/**
 * ConvertKit - PDF to Text Converter
 * 
 * Converts PDF files to plain text using pdftotext (poppler-utils) or a fallback.
 */

class PdfToText extends Converter
{
    public function __construct()
    {
        parent::__construct('pdf_to_text');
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
        $outputFilename = $this->generateOutputFilename('extracted_text', 'txt');
        $outputPath = $this->outputDir . '/' . $outputFilename;

        try {
            if (self::isToolAvailable('pdftotext')) {
                // Use pdftotext from poppler-utils
                $cmd = sprintf(
                    'pdftotext %s %s 2>&1',
                    escapeshellarg($inputPath),
                    escapeshellarg($outputPath)
                );
                $output = shell_exec($cmd);

                if (!file_exists($outputPath) || filesize($outputPath) === 0) {
                    // Try with -layout flag for better formatting
                    $cmd = sprintf(
                        'pdftotext -layout %s %s 2>&1',
                        escapeshellarg($inputPath),
                        escapeshellarg($outputPath)
                    );
                    shell_exec($cmd);
                }
            } else {
                // Fallback: try using PHP's basic text extraction
                // This is very basic and won't work well for most PDFs
                $content = file_get_contents($inputPath);
                if ($content === false) {
                    throw new \RuntimeException('Failed to read PDF file.');
                }

                // Strip PDF structural content and try to extract text between parentheses
                // This is a very crude fallback
                $text = '';
                if (preg_match_all('/\((.*?)\)/s', $content, $matches)) {
                    $text = implode("\n", $matches[1]);
                }
                // Also try to decode content streams
                $text = preg_replace_callback('/\\\\([0-7]{3})/', function($m) { return chr(octdec($m[1])); }, $text);
                $text = preg_replace('/\\\\n/', "\n", $text);
                $text = preg_replace('/\\\\r/', "\r", $text);
                $text = preg_replace('/\\\\(.)/', '$1', $text);
                $text = preg_replace('/[^\x20-\x7E\x0A\x0D\t]/', '', $text);

                if (empty(trim($text))) {
                    throw new \RuntimeException(
                        'pdftotext (poppler-utils) is not installed. ' .
                        'Please install it: sudo apt-get install poppler-utils'
                    );
                }

                file_put_contents($outputPath, $text);
            }

            if (!file_exists($outputPath)) {
                throw new \RuntimeException('Conversion failed: no output was generated.');
            }

            $outputSize = filesize($outputPath);
            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, $outputPath, $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }
}