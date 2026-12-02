<?php
/**
 * Pembuat file Excel (.xlsx) tanpa library eksternal.
 * Dipakai untuk export laporan agar hasilnya langsung rapi saat dibuka di Excel.
 */

function xlsx_col(int $i): string {
  $s = '';
  while ($i > 0) { $i--; $s = chr(65 + ($i % 26)) . $s; $i = intdiv($i, 26); }
  return $s;
}

function xlsx_esc($v): string {
  $v = str_replace(["\r\n", "\r"], "\n", (string)$v);
  return htmlspecialchars($v, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * @param string $path      tujuan file .xlsx
 * @param string $sheetName nama tab sheet
 * @param string $title     judul besar
 * @param array  $meta      baris keterangan di bawah judul
 * @param array  $headers   daftar ['label' => string, 'type' => 'text|center|num|signed']
 * @param array  $widths    lebar kolom (karakter)
 * @param array  $rows      baris data, nilai numerik untuk type num/signed
 * @param array  $summary   daftar ['label' => string, 'value' => string|int]
 */
function xlsx_write(string $path, string $sheetName, string $title, array $meta, array $headers, array $widths, array $rows, array $summary = []): bool {
  if (!class_exists('ZipArchive')) return false;

  $colCount = count($headers);
  $lastCol  = xlsx_col($colCount);
  $headerRow = 1 + count($meta) + 2;      // baris kop tabel
  $firstRow  = $headerRow + 1;
  $lastData  = $headerRow + count($rows);

  /* -------- Baris judul & keterangan -------- */
  $sheetRows = '';
  $mergeRefs = [];

  $sheetRows .= '<row r="1" ht="26" customHeight="1">'
    . '<c r="A1" s="1" t="inlineStr"><is><t>' . xlsx_esc($title) . '</t></is></c></row>';
  $mergeRefs[] = 'A1:' . $lastCol . '1';

  $r = 2;
  foreach ($meta as $line) {
    $sheetRows .= '<row r="' . $r . '" ht="18" customHeight="1">'
      . '<c r="A' . $r . '" s="2" t="inlineStr"><is><t>' . xlsx_esc($line) . '</t></is></c></row>';
    $mergeRefs[] = 'A' . $r . ':' . $lastCol . $r;
    $r++;
  }

  /* -------- Kop tabel -------- */
  $sheetRows .= '<row r="' . $headerRow . '" ht="30" customHeight="1">';
  foreach ($headers as $i => $h) {
    $ref = xlsx_col($i + 1) . $headerRow;
    $sheetRows .= '<c r="' . $ref . '" s="3" t="inlineStr"><is><t>' . xlsx_esc($h['label']) . '</t></is></c>';
  }
  $sheetRows .= '</row>';

  /* -------- Data -------- */
  if (!$rows) {
    $sheetRows .= '<row r="' . $firstRow . '" ht="22" customHeight="1">'
      . '<c r="A' . $firstRow . '" s="2" t="inlineStr"><is><t>Tidak ada transaksi pada filter/periode ini.</t></is></c></row>';
    $mergeRefs[] = 'A' . $firstRow . ':' . $lastCol . $firstRow;
  }

  $rowNo = $firstRow;
  foreach ($rows as $row) {
    $sheetRows .= '<row r="' . $rowNo . '" ht="20" customHeight="1">';
    foreach (array_values($row) as $i => $val) {
      $type = $headers[$i]['type'] ?? 'text';
      $ref  = xlsx_col($i + 1) . $rowNo;
      if ($type === 'num' || $type === 'signed') {
        $style = $type === 'signed' ? 7 : 6;
        $num   = is_numeric($val) ? (float)$val : 0;
        $sheetRows .= '<c r="' . $ref . '" s="' . $style . '"><v>' . rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.') . '</v></c>';
      } elseif ($type === 'center') {
        $sheetRows .= '<c r="' . $ref . '" s="5" t="inlineStr"><is><t>' . xlsx_esc($val) . '</t></is></c>';
      } else {
        $sheetRows .= '<c r="' . $ref . '" s="4" t="inlineStr"><is><t>' . xlsx_esc($val) . '</t></is></c>';
      }
    }
    $sheetRows .= '</row>';
    $rowNo++;
  }

  /* -------- Ringkasan -------- */
  $sumStart = max($lastData, $firstRow) + 2;
  if ($summary) {
    $sheetRows .= '<row r="' . ($sumStart - 1) . '" ht="12" customHeight="1"></row>';
    $sheetRows .= '<row r="' . $sumStart . '" ht="22" customHeight="1">'
      . '<c r="A' . $sumStart . '" s="8" t="inlineStr"><is><t>RINGKASAN</t></is></c></row>';
    $r = $sumStart + 1;
    foreach ($summary as $s) {
      $sheetRows .= '<row r="' . $r . '" ht="20" customHeight="1">'
        . '<c r="A' . $r . '" s="8" t="inlineStr"><is><t>' . xlsx_esc($s['label']) . '</t></is></c>'
        . '<c r="B' . $r . '" s="9"><v>' . (is_numeric($s['value']) ? (float)$s['value'] : 0) . '</v></c>'
        . '</row>';
      $r++;
    }
  }

  /* -------- Kumpulan lebar kolom -------- */
  $cols = '';
  foreach ($widths as $i => $w) {
    $n = $i + 1; $c = xlsx_col($n);
    $cols .= '<col min="' . $n . '" max="' . $n . '" width="' . $w . '" customWidth="1"/>';
  }

  $mergeXml = '';
  if ($mergeRefs) {
    $mergeXml = '<mergeCells count="' . count($mergeRefs) . '">';
    foreach ($mergeRefs as $m) { $mergeXml .= '<mergeCell ref="' . $m . '"/>'; }
    $mergeXml .= '</mergeCells>';
  }

  $autoFilter = count($rows) > 0
    ? '<autoFilter ref="A' . $headerRow . ':' . $lastCol . $lastData . '"/>'
    : '';

  $pane = '<pane ySplit="' . $headerRow . '" topLeftCell="A' . $firstRow . '" activePane="bottomLeft" state="frozen"/>'
        . '<selection pane="bottomLeft" activeCell="A' . $firstRow . '" sqref="A' . $firstRow . '"/>';

  $maxRow = $summary ? ($sumStart + count($summary)) : $lastData;
  if ($maxRow < 1) $maxRow = 1;

  $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<dimension ref="A1:' . $lastCol . $maxRow . '"/>'
    . '<sheetViews><sheetView showGridLines="0" workbookViewId="0">' . $pane . '</sheetView></sheetViews>'
    . '<sheetFormatPr defaultRowHeight="18"/>'
    . '<cols>' . $cols . '</cols>'
    . '<sheetData>' . $sheetRows . '</sheetData>'
    . $autoFilter
    . $mergeXml
    . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
    . '<pageSetup orientation="landscape" fitToWidth="1" paperSize="9"/>'
    . '</worksheet>';

  $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<numFmts count="2">'
    . '<numFmt numFmtId="164" formatCode="#,##0.##"/>'
    . '<numFmt numFmtId="165" formatCode="&quot;+&quot;#,##0.##;&quot;-&quot;#,##0.##;0"/>'
    . '</numFmts>'
    . '<fonts count="5">'
    . '<font><sz val="11"/><color rgb="FF22312A"/><name val="Calibri"/><family val="2"/></font>'
    . '<font><b/><sz val="11"/><color rgb="FF22312A"/><name val="Calibri"/><family val="2"/></font>'
    . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
    . '<font><b/><sz val="16"/><color rgb="FF0B5D1E"/><name val="Calibri"/><family val="2"/></font>'
    . '<font><sz val="10"/><color rgb="FF6B7A72"/><name val="Calibri"/><family val="2"/></font>'
    . '</fonts>'
    . '<fills count="4">'
    . '<fill><patternFill patternType="none"/></fill>'
    . '<fill><patternFill patternType="gray125"/></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FF0B5D1E"/><bgColor indexed="64"/></patternFill></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFEAF7EF"/><bgColor indexed="64"/></patternFill></fill>'
    . '</fills>'
    . '<borders count="2">'
    . '<border><left/><right/><top/><bottom/><diagonal/></border>'
    . '<border><left style="thin"><color rgb="FFDFE6E2"/></left><right style="thin"><color rgb="FFDFE6E2"/></right>'
    . '<top style="thin"><color rgb="FFDFE6E2"/></top><bottom style="thin"><color rgb="FFDFE6E2"/></bottom><diagonal/></border>'
    . '</borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="10">'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
    . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
    . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
    . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
    . '<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
    . '<xf numFmtId="164" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
    . '</cellXfs>'
    . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
    . '<dxfs count="0"/>'
    . '<tableStyles count="0" defaultTableStyle="TableStyleMedium2"/>'
    . '</styleSheet>';

  $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '</Types>';

  $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>';

  $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="' . xlsx_esc(mb_substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>'
    . '</workbook>';

  $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    . '</Relationships>';

  $zip = new ZipArchive();
  if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;

  $zip->addFromString('[Content_Types].xml', $contentTypes);
  $zip->addFromString('_rels/.rels', $rootRels);
  $zip->addFromString('xl/workbook.xml', $workbook);
  $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
  $zip->addFromString('xl/styles.xml', $styles);
  $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);

  return $zip->close();
}
