<?php
/**
 * Minimal, dependency-free .xlsx (OOXML) writer built on PHP's bundled ZipArchive.
 * No composer packages required. Supports multiple sheets, inline strings, and numeric cells.
 */

function xlsx_col_letter(int $colIndex): string
{
    $letter = '';
    while ($colIndex > 0) {
        $rem = ($colIndex - 1) % 26;
        $letter = chr(65 + $rem) . $letter;
        $colIndex = intdiv($colIndex - 1, 26);
    }
    return $letter;
}

function xlsx_xml_escape(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * @param int|float|string|null $value
 */
function xlsx_cell_xml(int $col, int $row, $value): string
{
    $ref = xlsx_col_letter($col) . $row;
    if ($value === null || $value === '') {
        return '<c r="' . $ref . '"/>';
    }
    if (is_int($value) || is_float($value)) {
        return '<c r="' . $ref . '"><v>' . (string) $value . '</v></c>';
    }
    return '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_xml_escape((string) $value) . '</t></is></c>';
}

function xlsx_sheet_xml(array $rows): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    $r = 1;
    foreach ($rows as $row) {
        $xml .= '<row r="' . $r . '">';
        $c = 1;
        foreach ($row as $cell) {
            $xml .= xlsx_cell_xml($c, $r, $cell);
            $c++;
        }
        $xml .= '</row>';
        $r++;
    }
    $xml .= '</sheetData></worksheet>';
    return $xml;
}

/**
 * Streams a .xlsx download and exits.
 * @param array<string, array<int, array<int, mixed>>> $sheets Sheet name => rows (each row is an array of cell values).
 */
function xlsx_download(array $sheets, string $filename): void
{
    if (!class_exists('ZipArchive')) {
        // Fallback: HTML-table-as-Excel, matching this codebase's other export pages, so the
        // button still works even if the ZipArchive extension isn't compiled into PHP.
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/\.xlsx$/', '.xls', $filename) . '"');
        echo "\xEF\xBB\xBF"; // BOM for Excel to render UTF-8 correctly
        foreach ($sheets as $sheetName => $rows) {
            echo '<h2>' . htmlspecialchars($sheetName) . '</h2><table border="1">';
            foreach ($rows as $row) {
                echo '<tr>';
                foreach ($row as $cell) {
                    echo '<td>' . htmlspecialchars((string) $cell) . '</td>';
                }
                echo '</tr>';
            }
            echo '</table><br>';
        }
        exit;
    }

    $tmpPath = tempnam(sys_get_temp_dir(), 'xlsx');
    unlink($tmpPath); // ZipArchive::CREATE requires the path not to exist yet (works on PHP 7.4+; ::OVERWRITE is 8.0+ only)
    $zip = new ZipArchive();
    $zip->open($tmpPath, ZipArchive::CREATE);

    $sheetNames = array_keys($sheets);
    $sheetCount = count($sheetNames);

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
        '<Default Extension="xml" ContentType="application/xml"/>' .
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
        '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    for ($i = 1; $i <= $sheetCount; $i++) {
        $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $contentTypes .= '</Types>';
    $zip->addFromString('[Content_Types].xml', $contentTypes);

    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
        '</Relationships>');

    $workbookSheets = '';
    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    for ($i = 1; $i <= $sheetCount; $i++) {
        $workbookSheets .= '<sheet name="' . xlsx_xml_escape($sheetNames[$i - 1]) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $workbookRels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
    }
    $stylesRid = $sheetCount + 1;
    $workbookRels .= '<Relationship Id="rId' . $stylesRid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $workbookRels .= '</Relationships>';
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);

    $zip->addFromString('xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
        '<sheets>' . $workbookSheets . '</sheets></workbook>');

    $zip->addFromString('xl/styles.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
        '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>' .
        '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>' .
        '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' .
        '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
        '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>' .
        '</styleSheet>');

    $i = 1;
    foreach ($sheets as $rows) {
        $zip->addFromString('xl/worksheets/sheet' . $i . '.xml', xlsx_sheet_xml($rows));
        $i++;
    }

    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmpPath));
    readfile($tmpPath);
    unlink($tmpPath);
    exit;
}
