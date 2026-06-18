<?php
/**
 * ConvertKit - Image Format Converter
 * 
 * Converts images between JPEG, PNG, GIF, and WebP formats using GD.
 */

class ImageConverter extends Converter
{
    public function __construct()
    {
        parent::__construct('image_convert');
    }

    public function getAllowedMimeTypes(): array
    {
        return [
            'image/jpeg',
            'image/pjpeg',
            'image/png',
            'image/gif',
            'image/webp',
        ];
    }

    /**
     * Get the list of target formats this converter supports.
     *
     * @return array<string, string> Format => Display name mapping
     */
    public function getTargetFormats(): array
    {
        $formats = [
            'JPEG' => 'JPEG (.jpg)',
            'PNG' => 'PNG (.png)',
            'GIF' => 'GIF (.gif)',
        ];

        if (self::isGdAvailable() && function_exists('imagewebp')) {
            $formats['WEBP'] = 'WebP (.webp)';
        }

        return $formats;
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $validation = $this->validateFile($file);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        if (!self::isGdAvailable()) {
            return [
                'success' => false,
                'error' => 'GD extension is not available. Please install php-gd.'
            ];
        }

        $inputPath = $file['tmp_name'];
        $inputSize = $file['size'];
        $targetFormat = strtoupper($options['format'] ?? 'PNG');
        $quality = (int)($options['quality'] ?? 85);

        // Validate target format
        $validFormats = ['JPEG', 'PNG', 'GIF', 'WEBP'];
        if (!in_array($targetFormat, $validFormats)) {
            return ['success' => false, 'error' => "Unsupported target format: {$targetFormat}"];
        }

        // For WebP, check if supported
        if ($targetFormat === 'WEBP' && !function_exists('imagewebp')) {
            return ['success' => false, 'error' => 'WebP encoding is not supported by your PHP GD installation.'];
        }

        try {
            // Load source image
            $sourceImage = $this->loadImage($inputPath);
            if (!$sourceImage) {
                throw new \RuntimeException('Failed to load source image. The file may be corrupted or in an unsupported format.');
            }

            $ext = strtolower($targetFormat === 'JPEG' ? 'jpg' : $targetFormat);
            $outputFilename = $this->generateOutputFilename('converted', $ext);
            $outputPath = $this->outputDir . '/' . $outputFilename;

            // Create a true color image for conversion
            $width = imagesx($sourceImage);
            $height = imagesy($sourceImage);

            $trueColorImage = imagecreatetruecolor($width, $height);
            if (!$trueColorImage) {
                imagedestroy($sourceImage);
                throw new \RuntimeException('Failed to create output image.');
            }

            // Preserve transparency for PNG/GIF/WebP
            if (in_array($targetFormat, ['PNG', 'GIF', 'WEBP'])) {
                imagealphablending($trueColorImage, false);
                imagesavealpha($trueColorImage, true);
                $transparent = imagecolorallocatealpha($trueColorImage, 0, 0, 0, 127);
                imagefill($trueColorImage, 0, 0, $transparent);
            }

            imagecopyresampled($trueColorImage, $sourceImage, 0, 0, 0, 0, $width, $height, $width, $height);

            // Save in target format
            $saved = false;
            switch ($targetFormat) {
                case 'JPEG':
                    $saved = imagejpeg($trueColorImage, $outputPath, $quality);
                    break;
                case 'PNG':
                    $pngQuality = (int)(($quality - 100) / 10); // Convert 0-100 to 0-9 (9 is most compression)
                    $pngQuality = max(0, min(9, -$pngQuality)); // Map quality to PNG compression
                    $saved = imagepng($trueColorImage, $outputPath, $pngQuality);
                    break;
                case 'GIF':
                    $saved = imagegif($trueColorImage, $outputPath);
                    break;
                case 'WEBP':
                    $saved = imagewebp($trueColorImage, $outputPath, $quality);
                    break;
            }

            imagedestroy($sourceImage);
            imagedestroy($trueColorImage);

            if (!$saved) {
                throw new \RuntimeException("Failed to save image as {$targetFormat}.");
            }

            $outputSize = filesize($outputPath);
            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
                'format' => $targetFormat,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Load an image from file, determining the type automatically.
     *
     * @param string $path
     * @return \GdImage|false
     */
    private function loadImage(string $path)
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return false;
        }

        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                return @imagecreatefromjpeg($path);
            case IMAGETYPE_PNG:
                return @imagecreatefrompng($path);
            case IMAGETYPE_GIF:
                return @imagecreatefromgif($path);
            case IMAGETYPE_WEBP:
                return @imagecreatefromwebp($path);
            default:
                return false;
        }
    }
}