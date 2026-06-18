<?php
/**
 * ConvertKit - PDF to Image Converter
 * 
 * Converts PDF pages to JPEG or PNG images using Imagick or Ghostscript.
 */

class PdfToImage extends Converter
{
    public function __construct()
    {
        parent::__construct('pdf_to_image');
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
        $imageFormat = strtoupper($options['format'] ?? 'JPEG');
        $resolution = (int)($options['resolution'] ?? 150);
        $page = (int)($options['page'] ?? 0);

        // Validate format
        if (!in_array($imageFormat, ['JPEG', 'PNG'])) {
            $imageFormat = 'JPEG';
        }

        $ext = strtolower($imageFormat === 'JPEG' ? 'jpg' : 'png');

        try {
            $outputFiles = [];

            if (self::isImagickAvailable('PDF') && self::isImagickAvailable($imageFormat)) {
                // Use Imagick for conversion
                $imagick = new Imagick();
                $imagick->setResolution($resolution, $resolution);
                $imagick->readImage($inputPath);

                $pageCount = $imagick->getNumberImages();

                // Determine which pages to process
                $pagesToProcess = [];
                if (isset($options['all_pages']) && $options['all_pages']) {
                    for ($i = 0; $i < $pageCount; $i++) {
                        $pagesToProcess[] = $i;
                    }
                } else {
                    $pagesToProcess[] = min(max($page, 0), $pageCount - 1);
                }

                foreach ($pagesToProcess as $p) {
                    $imagick->setIteratorIndex($p);
                    $outputFilename = $this->generateOutputFilename("page_" . ($p + 1), $ext);
                    $outputPath = $this->outputDir . '/' . $outputFilename;

                    $imagick->setImageFormat($imageFormat);

                    if ($imageFormat === 'JPEG') {
                        $imagick->setImageCompression(Imagick::COMPRESSION_JPEG);
                        $imagick->setImageCompressionQuality(90);
                    }

                    $imagick->writeImage($outputPath);
                    $outputFiles[] = [
                        'file' => $outputFilename,
                        'size' => filesize($outputPath),
                        'page' => $p + 1,
                    ];
                }

                $imagick->clear();
                $imagick->destroy();
            } elseif (self::isToolAvailable('gs')) {
                // Use Ghostscript as fallback
                $outputPrefix = $this->outputDir . '/gs_page_';
                $device = $imageFormat === 'JPEG' ? 'jpeg' : 'png16m';

                // Determine pages
                if (isset($options['all_pages']) && $options['all_pages']) {
                    $firstPage = 1;
                    $lastPage = null;
                } else {
                    $firstPage = max($page, 0) + 1;
                    $lastPage = $firstPage;
                }

                $cmd = sprintf(
                    'gs -dNOPAUSE -dBATCH -dSAFER -sDEVICE=%s -r%d -dFirstPage=%d',
                    escapeshellarg($device),
                    $resolution,
                    $firstPage
                );

                if ($lastPage !== null) {
                    $cmd .= sprintf(' -dLastPage=%d', $lastPage);
                }

                $cmd .= sprintf(
                    ' -sOutputFile=%s -f %s 2>&1',
                    escapeshellarg($outputPrefix . '%d.' . $ext),
                    escapeshellarg($inputPath)
                );

                $output = shell_exec($cmd);

                // Collect generated files
                $pattern = $outputPrefix . '*.' . $ext;
                $generatedFiles = glob($pattern);
                if ($generatedFiles) {
                    sort($generatedFiles);
                    foreach ($generatedFiles as $path) {
                        $basename = basename($path);
                        $outputFiles[] = [
                            'file' => $basename,
                            'size' => filesize($path),
                            'page' => (int) preg_replace('/[^0-9]/', '', str_replace($outputPrefix, '', $path)),
                        ];
                    }
                }
            } else {
                throw new \RuntimeException(
                    'No PDF-to-image tool available. Please install ImageMagick (php-imagick) or Ghostscript (gs).'
                );
            }

            if (empty($outputFiles)) {
                throw new \RuntimeException('No images were generated from the PDF.');
            }

            $totalOutputSize = array_sum(array_column($outputFiles, 'size'));

            $this->logConversion(
                $inputPath,
                $outputFiles[0]['file'],
                $inputSize,
                $totalOutputSize,
                'success'
            );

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
}