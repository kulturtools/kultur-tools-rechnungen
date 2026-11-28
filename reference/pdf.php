<?php
if (!defined('ABSPATH')) exit;
/** Server-side PDF renderer. Standard PDF only; NOT PDF/A-3 or ZUGFeRD. */
function ktr_pdf_text($value) {
    $value = (string) $value;
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);
    $result = iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $value);
    return $result === false ? '' : $result;
}
function ktr_pdf_money($number) { return number_format((float)$number, 2, ',', '.') . ' EUR'; }
function ktr_pdf_date($value) {
    $value = (string)$value;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $date->format('d.m.Y') : $value;
}
function ktr_pdf_download($inv, array $sender, array $recipient) {
    if (!class_exists('FPDF')) require_once __DIR__ . '/vendor/setasign/fpdf/fpdf.php';
    $meta = static function ($key) use ($inv) { return get_post_meta($inv->ID, 'ktr_' . $key, true); };
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetAutoPageBreak(true, 22);
    $pdf->SetMargins(20, 20, 20);
    $pdf->AddPage();
    $pdf->SetTitle(ktr_pdf_text('Rechnung ' . $meta('number')));
    $pdf->SetAuthor(ktr_pdf_text($sender['name'] ?? ''));
    $color = $sender['color'] ?? '#305b88';
    if (!preg_match('/^#[0-9a-f]{6}$/i', $color)) $color = '#305b88';
    $rgb = sscanf(substr($color, 1), '%02x%02x%02x');
    $pdf->SetDrawColor(...$rgb);
    $pdf->SetTextColor(35, 45, 55);
    $pdf->SetFont('Helvetica', 'B', 17);
    $pdf->Cell(0, 10, ktr_pdf_text($sender['name'] ?? ''), 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    foreach (['profession','street','zipcity','phone','email','website'] as $field) {
        if (!empty($sender[$field])) $pdf->Cell(0, 5, ktr_pdf_text($sender[$field]), 0, 1);
    }
    $pdf->Ln(8);
    $pdf->SetDrawColor(200, 205, 210);
    $pdf->Line(20, $pdf->GetY(), 190, $pdf->GetY());
    $pdf->Ln(6);
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(0, 7, ktr_pdf_text($recipient['name'] ?? ''), 0, 1);
    $pdf->SetFont('Helvetica', '', 10);
    foreach (preg_split('/\r\n|\r|\n/', (string)($recipient['address'] ?? '')) as $line) {
        if (trim($line) !== '') $pdf->Cell(0, 5, ktr_pdf_text($line), 0, 1);
    }
    $pdf->Ln(10);
    $pdf->SetFont('Helvetica', 'B', 19);
    $pdf->Cell(0, 10, 'Rechnung', 0, 1);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(0, 6, ktr_pdf_text('Nr. ' . $meta('number')), 0, 1);
    $pdf->Cell(0, 6, ktr_pdf_text('Rechnungsdatum: ' . ktr_pdf_date($meta('date'))), 0, 1);
    $pdf->Cell(0, 6, ktr_pdf_text('Leistungsdatum: ' . ktr_pdf_date($meta('service_date'))), 0, 1);
    $pdf->Ln(9);
    $pdf->SetFillColor(240, 243, 246);
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->Cell(91, 9, 'Leistung', 0, 0, 'L', true);
    $pdf->Cell(17, 9, 'Menge', 0, 0, 'R', true);
    $pdf->Cell(31, 9, 'Einzelpreis', 0, 0, 'R', true);
    $pdf->Cell(31, 9, 'Betrag', 0, 1, 'R', true);
    $rows = $meta('rows'); if (!is_array($rows)) $rows = [];
    $net = 0; $vat = 0; $rates = [];
    $pdf->SetFont('Helvetica', '', 9);
    foreach ($rows as $row) {
        $qty = (float)($row['qty'] ?? 0); $price = (float)($row['price'] ?? 0);
        $amount = round($qty * $price, 2); $net += $amount;
        $rate = (string)($row['rate'] ?? (($sender['tax_mode'] ?? 'standard') === 'standard' ? '19' : '0'));
        $percent = in_array($rate, ['19','7'], true) ? (int)$rate : 0;
        $vat += round($amount * $percent / 100, 2); $rates[$rate] = true;
        $desc = ktr_pdf_text($row['description'] ?? '');
        $height = max(8, 5 * max(1, ceil($pdf->GetStringWidth($desc) / 86)));
        if ($pdf->GetY() + $height > 265) $pdf->AddPage();
        $y = $pdf->GetY();
        $pdf->MultiCell(91, 5, $desc, 0, 'L');
        $actual = max($height, $pdf->GetY() - $y);
        $pdf->SetXY(111, $y);
        $pdf->Cell(17, 7, ktr_pdf_text((string)($row['qty'] ?? '')), 0, 0, 'R');
        $pdf->Cell(31, 7, ktr_pdf_money($price), 0, 0, 'R');
        $pdf->Cell(31, 7, ktr_pdf_money($qty * $price), 0, 0, 'R');
        $pdf->SetY($y + $actual + 2);
    }
    if ($pdf->GetY() > 233) $pdf->AddPage();
    $pdf->Ln(5);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(120, 7, 'Zwischensumme', 0, 0, 'R'); $pdf->Cell(50, 7, ktr_pdf_money($net), 0, 1, 'R');
    $pdf->Cell(120, 7, 'Umsatzsteuer', 0, 0, 'R'); $pdf->Cell(50, 7, ktr_pdf_money($vat), 0, 1, 'R');
    $pdf->SetFont('Helvetica', 'B', 12);
    $pdf->Cell(120, 10, 'Gesamtbetrag', 0, 0, 'R'); $pdf->Cell(50, 10, ktr_pdf_money($net + $vat), 0, 1, 'R');
    $pdf->SetFont('Helvetica', '', 9);
    $notices = [
        '0' => 'Fuer die mit 0 % gekennzeichneten Positionen wird keine Umsatzsteuer berechnet.',
        'small' => 'Gemaess § 19 UStG wird fuer die entsprechend gekennzeichneten Positionen keine Umsatzsteuer ausgewiesen.',
        'exempt' => 'Die entsprechend gekennzeichneten Leistungen sind gemaess § 4 Nr. 20 UStG von der Umsatzsteuer befreit.',
    ];
    foreach ($notices as $rate => $notice) if (isset($rates[$rate])) { $pdf->Ln(2); $pdf->MultiCell(0, 5, ktr_pdf_text($notice)); }
    if ($meta('note')) { $pdf->Ln(4); $pdf->MultiCell(0, 5, ktr_pdf_text($meta('note'))); }
    if (!empty($sender['iban']) || !empty($sender['bank']) || !empty($sender['bic'])) {
        $pdf->Ln(7); $pdf->SetFont('Helvetica', 'B', 9); $pdf->Cell(0, 6, 'Bankverbindung', 0, 1);
        $pdf->SetFont('Helvetica', '', 9);
        $holder = $sender['account_holder'] ?? $sender['name'] ?? '';
        foreach (['Kontoinhaber: ' . $holder, !empty($sender['bank']) ? 'Bank: ' . $sender['bank'] : '', 'IBAN: ' . ($sender['iban'] ?? ''), 'BIC: ' . ($sender['bic'] ?? '')] as $line) {
            if (trim($line, ' :') !== '') $pdf->Cell(0, 5, ktr_pdf_text($line), 0, 1);
        }
    }
    $filename = 'Rechnung-' . sanitize_file_name((string)$meta('number')) . '.pdf';
    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $pdf->Output('I');
    exit;
}
