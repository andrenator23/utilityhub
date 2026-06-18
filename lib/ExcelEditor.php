<?php
/**
 * ConvertKit - Excel Editor
 * 
 * In-browser spreadsheet editor. Reads .xlsx, .csv, .xls files.
 * Saves as .xlsx, .csv, or .json.
 * Uses ZipArchive + SimpleXML for .xlsx, fgetcsv for .csv,
 * LibreOffice for .xls fallback.
 */

class ExcelEditor extends Converter
{
    public function __construct()
    {
        parent::__construct('excel_editor');
    }

    public function getAllowedMimeTypes(): array
    {
        return [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-excel',
            'text/csv',
            'text/plain',
            'application/octet-stream',
        ];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $action = $options['action'] ?? 'read';

        if ($action === 'read') {
            return $this->readFile($file, $options);
        } elseif ($action === 'save') {
            return $this->saveFile($options);
        }

        return ['success' => false, 'error' => 'Unknown action.'];
    }

    /**
     * Read spreadsheet file and return data as JSON.
     */
    private function readFile(array $file, array $options): array
    {
        if (empty($file['tmp_name'])) {
            return ['success' => false, 'error' => 'No file uploaded.'];
        }

        $inputPath = $file['tmp_name'];
        $inputName = $file['name'];
        $inputSize = $file['size'];
        $ext = strtolower(pathinfo($inputName, PATHINFO_EXTENSION));

        try {
            $data = [];

            switch ($ext) {
                case 'xlsx':
                    $data = $this->readXlsx($inputPath);
                    break;
                case 'xls':
                    $data = $this->readXls($inputPath, $inputName);
                    break;
                case 'csv':
                    $delimiter = $options['delimiter'] ?? ',';
                    $data = $this->readCsv($inputPath, $delimiter);
                    break;
                default:
                    // Try CSV as default
                    $data = $this->readCsv($inputPath, ',');
                    if (empty($data)) {
                        throw new \RuntimeException("Unsupported file format: .{$ext}. Please upload .xlsx, .xls, or .csv.");
                    }
            }

            if (empty($data) || empty($data['rows'])) {
                throw new \RuntimeException('No data found in the spreadsheet.');
            }

            $this->logConversion($inputPath, '', $inputSize, strlen(json_encode($data)), 'success');

            return [
                'success' => true,
                'data' => $data,
                'filename' => $inputName,
                'input_size' => $inputSize,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Save spreadsheet data to a file.
     */
    private function saveFile(array $options): array
    {
        $data = $options['data'] ?? [];
        $format = $options['format'] ?? 'csv';
        $filename = $options['filename'] ?? 'spreadsheet';

        if (empty($data) || !isset($data['rows']) || empty($data['rows'])) {
            return ['success' => false, 'error' => 'No data to save.'];
        }

        try {
            $rows = $data['rows'];
            $safeName = $this->sanitizeFilename(pathinfo($filename, PATHINFO_FILENAME));

            switch ($format) {
                case 'xlsx':
                    return $this->writeXlsx($rows, $safeName);
                case 'csv':
                    return $this->writeCsv($rows, $safeName);
                case 'json':
                    return $this->writeJson($rows, $safeName);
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
     * Read .xlsx file using ZipArchive + SimpleXML.
     */
    private function readXlsx(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Failed to open .xlsx file (invalid ZIP archive).');
        }

        // Read shared strings
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $ss = simplexml_load_string($ssXml);
            if ($ss !== false) {
                foreach ($ss->si as $si) {
                    $text = '';
                    foreach ($si->t ?? [] as $t) {
                        $text .= (string)$t;
                    }
                    // Handle rich text runs
                    foreach ($si->r ?? [] as $r) {
                        foreach ($r->t ?? [] as $t) {
                            $text .= (string)$t;
                        }
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        // Read sheet data
        $rows = [];
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new \RuntimeException('No sheet1.xml found in .xlsx file.');
        }

        $sheet = simplexml_load_string($sheetXml);
        if ($sheet === false) {
            throw new \RuntimeException('Failed to parse sheet XML.');
        }

        // Register namespaces
        $ns = $sheet->getNamespaces(true);
        $mainNs = $ns[''] ?? '';

        $sheet->registerXPathNamespace('s', $mainNs);
        $xmlRows = $sheet->xpath('//s:sheetData/s:row') ?? [];

        $maxCol = 0;
        foreach ($xmlRows as $xmlRow) {
            $rowIndex = (int)($xmlRow['r'] ?? (count($rows) + 1));
            $cells = [];

            foreach ($xmlRow->c ?? [] as $cell) {
                $colRef = (string)($cell['r'] ?? '');
                $type = (string)($cell['t'] ?? '');
                $value = (string)($cell->v ?? '');

                // Convert column letter to index
                $colIndex = $this->columnLetterToIndex(preg_replace('/[0-9]/', '', $colRef));

                if ($type === 's' && isset($sharedStrings[(int)$value])) {
                    $cells[$colIndex] = $sharedStrings[(int)$value];
                } elseif ($type === 'b') {
                    $cells[$colIndex] = $value === '1' ? 'TRUE' : 'FALSE';
                } elseif ($type === 'e') {
                    $cells[$colIndex] = ''; // Error
                } else {
                    $cells[$colIndex] = $value;
                }

                if ($colIndex > $maxCol) {
                    $maxCol = $colIndex;
                }
            }

            // Pad row to full width
            $rowData = [];
            for ($c = 0; $c <= $maxCol; $c++) {
                $rowData[] = $cells[$c] ?? '';
            }

            $rows[] = $rowData;
        }

        // Generate column headers
        $columns = [];
        for ($c = 0; $c <= $maxCol; $c++) {
            $columns[] = $this->indexToColumnLetter($c);
        }

        return [
            'rows' => $rows,
            'columns' => $columns,
            'maxCol' => $maxCol,
            'rowCount' => count($rows),
            'format' => 'xlsx',
        ];
    }

    /**
     * Read .xls file via LibreOffice conversion.
     */
    private function readXls(string $path, string $inputName): array
    {
        // Try LibreOffice to convert .xls → .xlsx first
        $libreOfficeBin = null;
        if (self::isToolAvailable('libreoffice')) {
            $libreOfficeBin = 'libreoffice';
        } elseif (self::isToolAvailable('soffice')) {
            $libreOfficeBin = 'soffice';
        }

        if ($libreOfficeBin) {
            $tempDir = sys_get_temp_dir() . '/ck_xls_' . bin2hex(random_bytes(4));
            mkdir($tempDir, 0755, true);

            $tempInput = $tempDir . '/' . basename($inputName);
            copy($path, $tempInput);

            $cmd = sprintf(
                'HOME=%s %s --headless --convert-to xlsx --outdir %s %s 2>&1',
                escapeshellarg(sys_get_temp_dir()),
                escapeshellarg($libreOfficeBin),
                escapeshellarg($tempDir),
                escapeshellarg($tempInput)
            );

            $output = shell_exec($cmd);

            // Find converted file
            $convertedFile = $tempDir . '/' . pathinfo($inputName, PATHINFO_FILENAME) . '.xlsx';
            if (file_exists($convertedFile)) {
                try {
                    $data = $this->readXlsx($convertedFile);
                    // Clean up
                    $this->cleanDir($tempDir);
                    return $data;
                } catch (\Exception $e) {
                    $this->cleanDir($tempDir);
                    throw $e;
                }
            }

            $this->cleanDir($tempDir);
        }

        // Fallback: basic binary .xls parsing (very limited)
        $content = file_get_contents($path);
        $rows = [];
        $currentRow = [];
        $inCell = false;

        // Very basic text extraction from binary .xls
        // Look for text between SST entries or in cell records
        // This is extremely basic and will only extract plain text
        $text = preg_replace('/[^\x20-\x7E\x0A\x0D]/', "\n", $content);
        $lines = array_filter(explode("\n", $text), 'trim');
        $lines = array_values($lines);

        if (count($lines) > 5) {
            // Skip header garbage
            $startIdx = min(5, (int)(count($lines) * 0.1));
            $rows = [];
            $currentRow = [];

            foreach ($lines as $line) {
                $line = trim($line);
                if (strlen($line) < 2) continue;
                if (preg_match('/^[A-Z]+[0-9]+/', $line)) continue; // Skip cell references
                $currentRow[] = $line;
                if (count($currentRow) >= 10) {
                    $rows[] = $currentRow;
                    $currentRow = [];
                }
            }
            if (!empty($currentRow)) {
                $rows[] = $currentRow;
            }
        }

        if (empty($rows)) {
            throw new \RuntimeException(
                'Could not read .xls file. Please install LibreOffice for better .xls support: sudo apt-get install libreoffice'
            );
        }

        // Normalize row widths
        $maxCol = max(array_map('count', $rows));
        foreach ($rows as &$row) {
            while (count($row) < $maxCol) {
                $row[] = '';
            }
        }

        $columns = [];
        for ($c = 0; $c < $maxCol; $c++) {
            $columns[] = $this->indexToColumnLetter($c);
        }

        return [
            'rows' => $rows,
            'columns' => $columns,
            'maxCol' => $maxCol - 1,
            'rowCount' => count($rows),
            'format' => 'xls',
            'note' => 'Basic .xls extraction. Install LibreOffice for full support.',
        ];
    }

    /**
     * Read CSV file.
     */
    private function readCsv(string $path, string $delimiter = ','): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            throw new \RuntimeException('Failed to open CSV file.');
        }

        $rows = [];
        $maxCol = 0;

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if (empty($line)) continue;

            $values = str_getcsv($line, $delimiter);
            $rows[] = $values;

            if (count($values) > $maxCol) {
                $maxCol = count($values);
            }
        }

        fclose($handle);

        if (empty($rows)) {
            throw new \RuntimeException('CSV file is empty.');
        }

        // Normalize row widths
        foreach ($rows as &$row) {
            while (count($row) < $maxCol) {
                $row[] = '';
            }
        }

        $columns = [];
        for ($c = 0; $c < $maxCol; $c++) {
            $columns[] = $this->indexToColumnLetter($c);
        }

        return [
            'rows' => $rows,
            'columns' => $columns,
            'maxCol' => $maxCol - 1,
            'rowCount' => count($rows),
            'format' => 'csv',
        ];
    }

    /**
     * Write .xlsx file.
     */
    private function writeXlsx(array $rows, string $safeName): array
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('ZipArchive extension is required to create .xlsx files.');
        }

        $outputFilename = $this->generateOutputFilename($safeName, 'xlsx');
        $outputPath = $this->outputDir . '/' . $outputFilename;

        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE) !== true) {
            throw new \RuntimeException('Failed to create .xlsx file.');
        }

        // Build shared strings
        $sharedStrings = [];
        $stringMap = [];

        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $cellStr = (string)$cell;
                if (!isset($stringMap[$cellStr])) {
                    $stringMap[$cellStr] = count($sharedStrings);
                    $sharedStrings[] = $cellStr;
                }
            }
        }

        // [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $contentTypes .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
        $contentTypes .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
        $contentTypes .= '<Default Extension="xml" ContentType="application/xml"/>';
        $contentTypes .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        $contentTypes .= '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $contentTypes .= '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>';
        $contentTypes .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $contentTypes .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // _rels/.rels
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $rels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>';
        $rels .= '</Relationships>';
        $zip->addFromString('_rels/.rels', $rels);

        // xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $wbRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $wbRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>';
        $wbRels .= '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';
        $wbRels .= '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $wbRels .= '</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $workbook .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $workbook .= '<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>';
        $workbook .= '</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // xl/styles.xml (minimal)
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $styles .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $styles .= '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>';
        $styles .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
        $styles .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
        $styles .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
        $styles .= '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>';
        $styles .= '</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // xl/sharedStrings.xml
        $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($sharedStrings) . '" uniqueCount="' . count($sharedStrings) . '">';
        foreach ($sharedStrings as $str) {
            $ssXml .= '<si><t>' . htmlspecialchars($str, ENT_XML1, 'UTF-8') . '</t></si>';
        }
        $ssXml .= '</sst>';
        $zip->addFromString('xl/sharedStrings.xml', $ssXml);

        // xl/worksheets/sheet1.xml
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $sheetXml .= '<sheetData>';

        foreach ($rows as $rowIdx => $row) {
            $sheetXml .= '<row r="' . ($rowIdx + 1) . '">';
            foreach ($row as $colIdx => $cellValue) {
                $colRef = $this->indexToColumnLetter($colIdx) . ($rowIdx + 1);
                $cellValue = (string)$cellValue;

                if (isset($stringMap[$cellValue])) {
                    $ssIdx = $stringMap[$cellValue];
                    $sheetXml .= '<c r="' . $colRef . '" t="s"><v>' . $ssIdx . '</v></c>';
                } elseif (is_numeric($cellValue)) {
                    $sheetXml .= '<c r="' . $colRef . '"><v>' . $cellValue . '</v></c>';
                } elseif ($cellValue !== '') {
                    // Add to shared strings
                    $ssIdx = count($sharedStrings);
                    $sharedStrings[] = $cellValue;
                    $stringMap[$cellValue] = $ssIdx;
                    $sheetXml .= '<c r="' . $colRef . '" t="s"><v>' . $ssIdx . '</v></c>';
                }
            }
            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();

        $outputSize = filesize($outputPath);
        $this->logConversion('', $outputPath, 0, $outputSize, 'success');

        return [
            'success' => true,
            'output_file' => $outputFilename,
            'output_size' => $outputSize,
        ];
    }

    /**
     * Write CSV file.
     */
    private function writeCsv(array $rows, string $safeName): array
    {
        $outputFilename = $this->generateOutputFilename($safeName, 'csv');
        $outputPath = $this->outputDir . '/' . $outputFilename;

        $handle = fopen($outputPath, 'w');
        if (!$handle) {
            throw new \RuntimeException('Failed to create CSV file.');
        }

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        fclose($handle);

        $outputSize = filesize($outputPath);
        $this->logConversion('', $outputPath, 0, $outputSize, 'success');

        return [
            'success' => true,
            'output_file' => $outputFilename,
            'output_size' => $outputSize,
        ];
    }

    /**
     * Write JSON file (2D array).
     */
    private function writeJson(array $rows, string $safeName): array
    {
        $outputFilename = $this->generateOutputFilename($safeName, 'json');
        $outputPath = $this->outputDir . '/' . $outputFilename;

        // Convert to array of objects using first row as headers (if available)
        $jsonData = [];
        if (!empty($rows)) {
            $headers = $rows[0];
            $hasHeaders = !empty($headers);

            if ($hasHeaders && count($rows) > 1) {
                for ($i = 1; $i < count($rows); $i++) {
                    $obj = [];
                    foreach ($rows[$i] as $colIdx => $val) {
                        $key = $headers[$colIdx] ?? "col_{$colIdx}";
                        $obj[$key] = $val;
                    }
                    $jsonData[] = $obj;
                }
            } else {
                // Just use 2D array
                $jsonData = $rows;
            }
        }

        $json = json_encode($jsonData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('JSON encoding failed: ' . json_last_error_msg());
        }

        file_put_contents($outputPath, $json);

        $outputSize = filesize($outputPath);
        $this->logConversion('', $outputPath, 0, $outputSize, 'success');

        return [
            'success' => true,
            'output_file' => $outputFilename,
            'output_size' => $outputSize,
        ];
    }

    /**
     * Convert column letter (A, B, C...) to numeric index.
     */
    private function columnLetterToIndex(string $letter): int
    {
        $letter = strtoupper($letter);
        $index = 0;
        $len = strlen($letter);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letter[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }

    /**
     * Convert numeric column index to letter (0 → A, 1 → B...).
     */
    private function indexToColumnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(ord('A') + ($index % 26)) . $letter;
            $index = (int)($index / 26) - 1;
        }
        return $letter;
    }

    /**
     * Recursively clean a directory.
     */
    private function cleanDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->cleanDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}