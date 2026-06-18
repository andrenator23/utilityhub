<?php
/**
 * ConvertKit - PDF to DOC/DOCX Converter
 * 
 * Converts PDF files to DOC or DOCX format using LibreOffice CLI.
 */

class PdfToDoc extends Converter
{
    private string $targetFormat;

    public function __construct(string $targetFormat = 'docx')
    {
        $this->targetFormat = $targetFormat;
        parent::__construct('pdf_to_' . $targetFormat);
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

        if (!self::isToolAvailable('soffice') && !self::isToolAvailable('libreoffice')) {
            return [
                'success' => false,
                'error' => 'LibreOffice is not available. Please install it: sudo apt-get install libreoffice'
            ];
        }

        $inputPath = $file['tmp_name'];
        $inputSize = $file['size'];

        // Use a directory for LibreOffice's output
        $outputDir = $this->outputDir;

        try {
            $libreOfficeBin = self::isToolAvailable('libreoffice') ? 'libreoffice' : 'soffice';

            // LibreOffice needs the input to have the correct extension
            $tempInputPath = $this->uploadDir . '/' . $this->sanitizeFilename($file['name']);

            // Copy uploaded file with proper name
            if (!copy($inputPath, $tempInputPath)) {
                throw new \RuntimeException('Failed to copy uploaded file for processing.');
            }

            // Determine output filter based on target format
            $filter = $this->targetFormat === 'docx' ? 'MS Word 2007 XML' : 'MS Word 97';

            $cmd = sprintf(
                'HOME=%s %s --headless --convert-to "%s:writer_%s_Export" --outdir %s %s 2>&1',
                escapeshellarg(sys_get_temp_dir()),
                escapeshellarg($libreOfficeBin),
                escapeshellarg($this->targetFormat),
                escapeshellarg($filter),
                escapeshellarg($outputDir),
                escapeshellarg($tempInputPath)
            );

            $output = shell_exec($cmd);

            // Clean up temp file
            if (file_exists($tempInputPath)) {
                unlink($tempInputPath);
            }

            // The output filename should be the input basename with the new extension
            $expectedOutput = $outputDir . '/' . pathinfo($file['name'], PATHINFO_FILENAME) . '.' . $this->targetFormat;

            if (!file_exists($expectedOutput)) {
                // Try to find any generated file in the output dir
                $pattern = $outputDir . '/' . pathinfo($file['name'], PATHINFO_FILENAME) . '.*';
                $generatedFiles = glob($pattern);
                if (!empty($generatedFiles)) {
                    $expectedOutput = $generatedFiles[0];
                } else {
                    throw new \RuntimeException(
                        'LibreOffice conversion failed. Command output: ' . htmlspecialchars(substr($output ?? '', 0, 500))
                    );
                }
            }

            // Rename to a clean output filename
            $outputExtension = strtolower(pathinfo($expectedOutput, PATHINFO_EXTENSION));
            $outputFilename = $this->generateOutputFilename(
                'converted_document',
                $outputExtension
            );
            $outputPath = $outputDir . '/' . $outputFilename;

            if (!rename($expectedOutput, $outputPath)) {
                // If rename fails, use the original filename
                $outputFilename = basename($expectedOutput);
            }

            if (!file_exists($outputPath)) {
                // Check if file is still at expectedOutput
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