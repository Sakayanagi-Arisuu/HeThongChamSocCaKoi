<?php
if (!function_exists('report_parse_date')) {
    function report_parse_date(?string $value, string $fallback): string
    {
        $value = trim((string)$value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $fallback;
        }
        $dt = DateTime::createFromFormat('Y-m-d', $value);
        return $dt ? $dt->format('Y-m-d') : $fallback;
    }
}

if (!function_exists('report_date_range')) {
    function report_date_range(int $defaultDays = 30): array
    {
        $today = date('Y-m-d');
        $defaultFrom = date('Y-m-d', strtotime('-' . max(1, $defaultDays - 1) . ' days'));

        $range = $_GET['range'] ?? '';
        if ($range && empty($_GET['from']) && empty($_GET['to']) && empty($_GET['start_date']) && empty($_GET['end_date'])) {
            $days = match ($range) {
                '7days' => 7,
                '30days' => 30,
                '90days' => 90,
                '365days' => 365,
                'this_month' => (int)date('d'),
                default => $defaultDays,
            };
            $defaultFrom = date('Y-m-d', strtotime('-' . max(1, $days - 1) . ' days'));
        }

        $from = report_parse_date($_GET['from'] ?? ($_GET['start_date'] ?? ''), $defaultFrom);
        $to = report_parse_date($_GET['to'] ?? ($_GET['end_date'] ?? ''), $today);

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from,
            'to' => $to,
            'from_ts' => $from . ' 00:00:00',
            'to_ts' => $to . ' 23:59:59',
        ];
    }
}

if (!function_exists('report_bind_params')) {
    function report_bind_params(mysqli_stmt $stmt, string $types, array $params): void
    {
        if ($types === '') {
            return;
        }
        $bind = [$types];
        foreach ($params as $idx => $value) {
            $bind[] = &$params[$idx];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind);
    }
}

if (!function_exists('report_query')) {
    function report_query(mysqli $conn, string $sql, string $types = '', array $params = []): mysqli_result
    {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Không chuẩn bị được truy vấn báo cáo: ' . $conn->error);
        }
        report_bind_params($stmt, $types, $params);
        if (!$stmt->execute()) {
            throw new RuntimeException('Không chạy được truy vấn báo cáo: ' . $stmt->error);
        }
        return $stmt->get_result();
    }
}

if (!function_exists('report_requested_format')) {
    function report_requested_format(): string
    {
        $format = strtolower(trim((string)($_GET['format'] ?? 'csv')));
        return in_array($format, ['xlsx', 'excel'], true) ? 'xlsx' : 'csv';
    }
}

if (!function_exists('report_safe_filename')) {
    function report_safe_filename(string $filename): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $filename);
        return trim($safe, '._') ?: 'report';
    }
}

if (!function_exists('report_csv_start')) {
    function report_csv_start(string $filename): void
    {
        if (report_requested_format() === 'xlsx') {
            $baseName = preg_replace('/\.csv$/i', '', $filename);
            $GLOBALS['REPORT_XLSX_CONTEXT'] = [
                'filename' => report_safe_filename($baseName . '.xlsx'),
                'rows' => [],
            ];
            register_shutdown_function('report_xlsx_shutdown');
            return;
        }

        $safe = report_safe_filename($filename);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safe . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo "\xEF\xBB\xBF";
    }
}

if (!function_exists('report_csv_row')) {
    function report_csv_row($out, array $row): void
    {
        if (isset($GLOBALS['REPORT_XLSX_CONTEXT'])) {
            $GLOBALS['REPORT_XLSX_CONTEXT']['rows'][] = $row;
            return;
        }

        fputcsv($out, $row);
    }
}

if (!function_exists('report_money_value')) {
    function report_money_value($value): string
    {
        return number_format((float)$value, 2, '.', '');
    }
}

if (!function_exists('report_xlsx_shutdown')) {
    function report_xlsx_shutdown(): void
    {
        if (empty($GLOBALS['REPORT_XLSX_CONTEXT']) || headers_sent()) {
            return;
        }

        $context = $GLOBALS['REPORT_XLSX_CONTEXT'];
        unset($GLOBALS['REPORT_XLSX_CONTEXT']);
        report_xlsx_output($context['filename'], $context['rows']);
    }
}

if (!function_exists('report_xlsx_output')) {
    function report_xlsx_output(string $filename, array $rows): void
    {
        $xlsx = report_xlsx_build($rows, pathinfo($filename, PATHINFO_FILENAME));

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . report_safe_filename($filename) . '"');
        header('Content-Length: ' . strlen($xlsx));
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $xlsx;
    }
}

if (!function_exists('report_xlsx_build')) {
    function report_xlsx_build(array $rows, string $sheetName = 'Bao cao'): string
    {
        $sheetName = report_xlsx_sheet_name($sheetName);
        $createdAt = gmdate('Y-m-d\TH:i:s\Z');

        $files = [
            '[Content_Types].xml' => report_xlsx_content_types_xml(),
            '_rels/.rels' => report_xlsx_root_rels_xml(),
            'docProps/app.xml' => report_xlsx_app_xml($sheetName),
            'docProps/core.xml' => report_xlsx_core_xml($createdAt),
            'xl/workbook.xml' => report_xlsx_workbook_xml($sheetName),
            'xl/_rels/workbook.xml.rels' => report_xlsx_workbook_rels_xml(),
            'xl/styles.xml' => report_xlsx_styles_xml(),
            'xl/worksheets/sheet1.xml' => report_xlsx_sheet_xml($rows),
        ];

        return report_zip_store($files);
    }
}

if (!function_exists('report_xlsx_xml_escape')) {
    function report_xlsx_xml_escape($value): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', (string)$value);
        return htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}

if (!function_exists('report_xlsx_sheet_name')) {
    function report_xlsx_sheet_name(string $sheetName): string
    {
        $sheetName = preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', $sheetName);
        $sheetName = trim(preg_replace('/\s+/', ' ', $sheetName));
        if ($sheetName === '') {
            $sheetName = 'Bao cao';
        }
        return function_exists('mb_substr') ? mb_substr($sheetName, 0, 31, 'UTF-8') : substr($sheetName, 0, 31);
    }
}

if (!function_exists('report_xlsx_column_name')) {
    function report_xlsx_column_name(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }
        return $name;
    }
}

if (!function_exists('report_xlsx_is_number')) {
    function report_xlsx_is_number($value): bool
    {
        if (is_int($value) || is_float($value)) {
            return true;
        }

        if (!is_string($value)) {
            return false;
        }

        $value = trim($value);
        if ($value === '' || !preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            return false;
        }

        return !preg_match('/^-?0\d+/', $value);
    }
}

if (!function_exists('report_xlsx_sheet_xml')) {
    function report_xlsx_sheet_xml(array $rows): string
    {
        $maxColumns = 1;
        foreach ($rows as $row) {
            $maxColumns = max($maxColumns, count($row));
        }

        $lastColumn = report_xlsx_column_name($maxColumns);
        $lastRow = max(1, count($rows));
        $xmlRows = '';

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $xmlRows .= '<row r="' . $rowNumber . '">';
            for ($colIndex = 1; $colIndex <= $maxColumns; $colIndex++) {
                $value = $row[$colIndex - 1] ?? '';
                $cellRef = report_xlsx_column_name($colIndex) . $rowNumber;
                $style = $rowNumber === 1 ? ' s="1"' : '';

                if ($rowNumber > 1 && report_xlsx_is_number($value)) {
                    $xmlRows .= '<c r="' . $cellRef . '"' . $style . '><v>' . report_xlsx_xml_escape($value) . '</v></c>';
                } else {
                    $xmlRows .= '<c r="' . $cellRef . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . report_xlsx_xml_escape($value) . '</t></is></c>';
                }
            }
            $xmlRows .= '</row>';
        }

        if ($xmlRows === '') {
            $xmlRows = '<row r="1"></row>';
        }

        $cols = '';
        for ($i = 1; $i <= $maxColumns; $i++) {
            $cols .= '<col min="' . $i . '" max="' . $i . '" width="18" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . $xmlRows . '</sheetData>'
            . '<autoFilter ref="A1:' . $lastColumn . $lastRow . '"/>'
            . '</worksheet>';
    }
}

if (!function_exists('report_xlsx_styles_xml')) {
    function report_xlsx_styles_xml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '<dxfs count="0"/><tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>'
            . '</styleSheet>';
    }
}

if (!function_exists('report_xlsx_content_types_xml')) {
    function report_xlsx_content_types_xml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }
}

if (!function_exists('report_xlsx_root_rels_xml')) {
    function report_xlsx_root_rels_xml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }
}

if (!function_exists('report_xlsx_workbook_xml')) {
    function report_xlsx_workbook_xml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . report_xlsx_xml_escape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }
}

if (!function_exists('report_xlsx_workbook_rels_xml')) {
    function report_xlsx_workbook_rels_xml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }
}

if (!function_exists('report_xlsx_app_xml')) {
    function report_xlsx_app_xml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            . 'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>KoiCareS</Application><DocSecurity>0</DocSecurity><ScaleCrop>false</ScaleCrop>'
            . '<HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>1</vt:i4></vt:variant></vt:vector></HeadingPairs>'
            . '<TitlesOfParts><vt:vector size="1" baseType="lpstr"><vt:lpstr>' . report_xlsx_xml_escape($sheetName) . '</vt:lpstr></vt:vector></TitlesOfParts>'
            . '</Properties>';
    }
}

if (!function_exists('report_xlsx_core_xml')) {
    function report_xlsx_core_xml(string $createdAt): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>KoiCareS</dc:creator><cp:lastModifiedBy>KoiCareS</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $createdAt . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $createdAt . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }
}

if (!function_exists('report_zip_store')) {
    function report_zip_store(array $files): string
    {
        $zip = '';
        $central = '';
        $offset = 0;

        foreach ($files as $name => $content) {
            $crc = crc32($content);
            if ($crc < 0) {
                $crc += 4294967296;
            }
            $size = strlen($content);
            $nameLength = strlen($name);

            $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0) . $name;
            $zip .= $localHeader . $content;

            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset) . $name;
            $offset += strlen($localHeader) + $size;
        }

        $fileCount = count($files);
        return $zip . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $fileCount, $fileCount, strlen($central), $offset, 0);
    }
}

if (!function_exists('report_csv_error')) {
    function report_csv_error(Throwable $e): void
    {
        unset($GLOBALS['REPORT_XLSX_CONTEXT']);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo 'Không thể xuất báo cáo: ' . $e->getMessage();
        exit;
    }
}
