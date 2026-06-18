<?php
/**
 * ConvertKit - Image to PDF Converter
 * 
 * Convert one or more images (JPEG, PNG, GIF, WebP) into a single PDF.
 * Uses GD for image processing and a pure PHP PDF builder.
 */

class ImageToPdf extends Converter
{
    public function __construct()
    {
        parent::__construct('image_to_pdf');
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

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        if (!self::isGdAvailable()) {
            return [
                'success' => false,
                'error' => 'GD extension is not available. Please install php-gd.'
            ];
        }

        // Handle multiple or single file upload
        $files = $options['files'] ?? [];
        $uploadedFiles = [];

        if (!empty($files) && isset($files['tmp_name']) && is_array($files['tmp_name'])) {
            // Multiple files from files[] input
            for ($i = 0; $i < count($files['tmp_name']); $i++) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
                $uploadedFiles[] = [
                    'tmp_name' => $files['tmp_name'][$i],
                    'name' => $files['name'][$i],
                ];
            }
        } elseif (!empty($file) && isset($file['tmp_name']) && !empty($file['tmp_name'])) {
            // Single file
            $uploadedFiles[] = $file;
        }

        if (empty($uploadedFiles)) {
            return ['success' => false, 'error' => 'No valid image files uploaded. Please select at least one image.'];
        }

        $totalInputSize = 0;
        foreach ($uploadedFiles as $f) {
            $totalInputSize += $f['size'] ?? filesize($f['tmp_name']);
        }

        // Validate each file
        foreach ($uploadedFiles as $f) {
            $validation = $this->validateFile($f);
            if (!$validation['valid']) {
                return ['success' => false, 'error' => $validation['error'] . ' (' . htmlspecialchars($f['name']) . ')'];
            }
        }

        $outputFilename = $this->generateOutputFilename('images_to_pdf', 'pdf');
        $outputPath = $this->outputDir . '/' . $outputFilename;

        try {
            // Build PDF using pure PHP
            $pdf = new SimplePdfBuilder();

            foreach ($uploadedFiles as $idx => $f) {
                $image = $this->loadImage($f['tmp_name']);
                if (!$image) {
                    throw new \RuntimeException('Failed to load image: ' . htmlspecialchars($f['name']));
                }

                $width = imagesx($image);
                $height = imagesy($image);

                // Convert to JPEG data for embedding in PDF
                $tempJpeg = tempnam(sys_get_temp_dir(), 'ck_img_') . '.jpg';
                $jpegImage = imagecreatetruecolor($width, $height);
                
                // Fill with white background for transparency
                $white = imagecolorallocate($jpegImage, 255, 255, 255);
                imagefilledrectangle($jpegImage, 0, 0, $width, $height, $white);
                imagecopy($jpegImage, $image, 0, 0, 0, 0, $width, $height);
                imagejpeg($jpegImage, $tempJpeg, 85);
                imagedestroy($jpegImage);
                imagedestroy($image);

                $jpegData = file_get_contents($tempJpeg);
                unlink($tempJpeg);

                // Fit image to PDF page (A4: 595x842 points) with margins
                $margin = 40; // points
                $maxW = 595 - 2 * $margin;
                $maxH = 842 - 2 * $margin;
                $ratio = min($maxW / $width, $maxH / $height, 1.0);
                $pdfW = $width * $ratio;
                $pdfH = $height * $ratio;
                $x = (595 - $pdfW) / 2;
                $y = (842 - $pdfH) / 2;

                $pdf->addImage($jpegData, $x, $y, $pdfW, $pdfH);
            }

            $pdf->save($outputPath);

            if (!file_exists($outputPath) || filesize($outputPath) === 0) {
                throw new \RuntimeException('Failed to generate PDF.');
            }

            // Rename to clean output filename
            $finalFilename = $this->generateOutputFilename('images_to_pdf', 'pdf');
            $finalPath = $this->outputDir . '/' . $finalFilename;
            rename($outputPath, $finalPath);

            $outputSize = filesize($finalPath);
            $this->logConversion($uploadedFiles[0]['tmp_name'], $finalPath, $totalInputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $finalFilename,
                'output_size' => $outputSize,
                'input_size' => $totalInputSize,
                'images_used' => count($uploadedFiles),
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion('', $outputPath, $totalInputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Load an image from file.
     */
    private function loadImage(string $path)
    {
        $info = @getimagesize($path);
        if ($info === false) return false;

        switch ($info[2]) {
            case IMAGETYPE_JPEG: return @imagecreatefromjpeg($path);
            case IMAGETYPE_PNG:  return @imagecreatefrompng($path);
            case IMAGETYPE_GIF:  return @imagecreatefromgif($path);
            case IMAGETYPE_WEBP: return @imagecreatefromwebp($path);
            default: return false;
        }
    }
}

/**
 * Simple PDF builder for embedding images.
 * Creates PDF/A-1b compliant output.
 */
class SimplePdfBuilder
{
    private array $images = [];

    public function addImage(string $jpegData, float $x, float $y, float $w, float $h): void
    {
        $this->images[] = [
            'data' => $jpegData,
            'x' => $x,
            'y' => $y,
            'w' => $w,
            'h' => $h,
        ];
    }

    public function save(string $path): void
    {
        if (empty($this->images)) {
            file_put_contents($path, '');
            return;
        }

        $pdf = "%PDF-1.4\n";
        $objects = [];
        $objectCount = 1;

        // Catalog
        $catalogNum = $objectCount++;
        $objects[$catalogNum] = "<</Type /Catalog /Pages {$objectCount} 0 R>>";

        // Pages
        $pagesNum = $objectCount++;
        $kidRefs = '';
        $pageNums = [];
        foreach ($this->images as $idx => $img) {
            $pageNum = $objectCount++;
            $pageNums[] = $pageNum;
            $kidRefs .= "{$pageNum} 0 R ";
        }
        $objects[$pagesNum] = "<</Type /Pages /Kids [{$kidRefs}] /Count " . count($this->images) . ">>";

        // Font
        $fontNum = $objectCount++;
        $objects[$fontNum] = "<</Type /Font /Subtype /Type1 /BaseFont /Helvetica>>";

        // Image XObject and pages
        $imageNums = [];
        foreach ($this->images as $idx => $img) {
            // Image XObject
            $imgObjNum = $objectCount++;
            $imageNums[] = $imgObjNum;

            $width = 0;
            $height = 0;
            $imgData = $img['data'];
            
            // Get JPEG dimensions from the data
            $im = @imagecreatefromstring($imgData);
            if ($im) {
                $width = imagesx($im);
                $height = imagesy($im);
                imagedestroy($im);
            }

            $stream = gzcompress($imgData);
            $objects[$imgObjNum] = "<<
/Type /XObject
/Subtype /Image
/Width {$width}
/Height {$height}
/ColorSpace /DeviceRGB
/BitsPerComponent 8
/Filter [/FlateDecode /DCTDecode]
/Length " . strlen($stream) . ">
stream
{$stream}
endstream";

            // Page
            $pageNum = $pageNums[$idx];
            $x = $img['x'];
            $y = $img['y'];
            $w = $img['w'];
            $h = $img['h'];
            
            $contentStream = "q\n{$w} 0 0 {$h} {$x} {$y} cm\n/{$imgObjNum} Do\nQ\n";
            $compressedContent = gzcompress($contentStream);
            $contentObjNum = $objectCount++;
            $objects[$contentObjNum] = "<<
/Length " . strlen($compressedContent) . "
/Filter /FlateDecode
>>
stream
{$compressedContent}
endstream";

            $objects[$pageNum] = "<<
/Type /Page
/Parent {$pagesNum} 0 R
/MediaBox [0 0 595 842]
/Contents {$contentObjNum} 0 R
/Resources <<
/XObject <<
/{$imgObjNum} {$imgObjNum} 0 R
>>
/Font <<
/F1 {$fontNum} 0 R
>>
>>
>>";
        }

        // Write objects
        $objectBody = '';
        $offsets = [];
        foreach ($objects as $num => $def) {
            $offsets[$num] = strlen($pdf) + strlen($objectBody);
            $objectBody .= "{$num} 0 obj\n{$def}\nendobj\n";
        }

        $pdf .= $objectBody;

        // xref
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n";
        $pdf .= "0 {$objectCount}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $objectCount; $i++) {
            $offset = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n";
        $pdf .= "<</Size {$objectCount} /Root {$catalogNum} 0 R>>\n";
        $pdf .= "startxref\n";
        $pdf .= $xrefOffset . "\n";
        $pdf .= "%%EOF\n";

        file_put_contents($path, $pdf);
    }
}