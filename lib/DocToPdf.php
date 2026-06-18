<?php
/**
 * ConvertKit - DOC/DOCX to PDF Converter
 * 
 * Converts DOC or DOCX files to PDF using LibreOffice CLI.
 */

class DocToPdf extends Converter
{
    public function __construct()
    {
        parent::__construct('doc_to_pdf');
    }

    public function getAllowedMimeTypes(): array
    {
        return [
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/octet-stream', // Some systems report DOC files as this
        ];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $validation = $this->validateFile($file);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        if (!self::isToolAvailable('soffice') && !self::isToolAvailable('libreoffice')) {
            return [
                'success' => false,
                'error' => 'LibreOffice is not available. Please install it: sudo apt-get install libreoffice'
            ];
        }

        $inputPath = $file['tmp_name'];
        $inputSize = $file['size'];
        $outputDir = $this->outputDir;

        try {
            $libreOfficeBin = self::isToolAvailable('libreoffice') ? 'libreoffice' : 'soffice';

            // LibreOffice needs the input to have the correct extension
            $originalName = $this->sanitizeFilename($file['name']);
            $tempInputPath = $this->uploadDir . '/' . $originalName;

            // Copy uploaded file with proper name
            if (!copy($inputPath, $tempInputPath)) {
                throw new \RuntimeException('Failed to copy uploaded file for processing.');
            }

            $cmd = sprintf(
                'HOME=%s %s --headless --convert-to pdf --outdir %s %s 2>&1',
                escapeshellarg(sys_get_temp_dir()),
                escapeshellarg($libreOfficeBin),
                escapeshellarg($outputDir),
                escapeshellarg($tempInputPath)
            );

            $output = shell_exec($cmd);

            // Clean up temp file
            if (file_exists($tempInputPath)) {
                unlink($tempInputPath);
            }

            // Expected output: input filename with .pdf extension
            $expectedOutput = $outputDir . '/' . pathinfo($originalName, PATHINFO_FILENAME) . '.pdf';

            if (!file_exists($expectedOutput)) {
                // Try to find any PDF generated
                $pattern = $outputDir . '/' . pathinfo($originalName, PATHINFO_FILENAME) . '*.pdf';
                $generatedFiles = glob($pattern);
                if (!empty($generatedFiles)) {
                    $expectedOutput = $generatedFiles[0];
                } else {
                    throw new \RuntimeException(
                        'Conversion failed. LibreOffice output: ' . htmlspecialchars(substr($output ?? '', 0, 500))
                    );
                }
            }

            // Rename to clean filename
            $outputFilename = $this->generateOutputFilename('converted', 'pdf');
            $outputPath = $outputDir . '/' . $outputFilename;

            if (!rename($expectedOutput, $outputPath)) {
                $outputFilename = basename($expectedOutput);
            }

            if (!file_exists($outputPath)) {
                if (file_exists($expectedOutput)) {
                    $outputFilename = basename($expectedOutput);
                    $outputPath = $expectedOutput;
                } else {
                    throw new \RuntimeException('Output file was not created.');
                }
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
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }
}