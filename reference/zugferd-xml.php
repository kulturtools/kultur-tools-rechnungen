<?php
if (!defined('ABSPATH')) exit;
/** Experimental EN16931 CII XML export. Not a validation certificate. */
function ktr_xml_address($street, $postal_city) {
    $street = trim((string)$street);
    if (!$street || !preg_match('/^\s*(\d{5})\s+(.+?)\s*$/u', (string)$postal_city, $m)) {
        throw new RuntimeException('Straße sowie PLZ und Ort (z. B. 70182 Stuttgart) müssen eindeutig vorliegen.');
    }
    return [$street, $m[1], $m[2], 'DE'];
}
function ktr_xml_recipient_address(array $recipient) {
    if (!empty($recipient['street']) && !empty($recipient['postal_code']) && !empty($recipient['city'])) {
        $country=strtoupper(trim((string)($recipient['country']??'DE')));
        if(!preg_match('/^[A-Z]{2}$/',$country)) throw new RuntimeException('Ungültiger Ländercode in der Empfängeradresse.');
        return [trim((string)$recipient['street']),trim((string)$recipient['postal_code']),trim((string)$recipient['city']),$country];
    }
    // Legacy snapshots are immutable: support unambiguous old two-line and comma-separated German addresses.
    $address = trim((string)($recipient['address'] ?? ''));
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $address))));
    if (count($lines) === 2) return ktr_xml_address($lines[0], $lines[1]);
    if (count($lines) === 1 && preg_match('/^(.+?),\s*(\d{5})\s+(.+)$/u',$lines[0],$m)) return [trim($m[1]),$m[2],trim($m[3]),'DE'];
    throw new RuntimeException('Empfängeradresse der bestehenden Rechnung ist nicht eindeutig. Bitte Rechnung mit strukturierten Empfängerfeldern neu erstellen; bestehende Rechnungen bleiben unverändert.');
}
function ktr_zugferd_xml_generate($invoice, array $sender, array $recipient) {
    if (!class_exists('horstoeko\\zugferd\\quick\\ZugferdQuickDescriptor')) throw new RuntimeException('ZUGFeRD-Composer-Bibliothek fehlt.');
    $id = (int)$invoice->ID;
    $number = (string)get_post_meta($id, 'ktr_number', true);
    $date = (string)get_post_meta($id, 'ktr_date', true);
    $service = (string)get_post_meta($id, 'ktr_service_date', true);
    $rows = get_post_meta($id, 'ktr_rows', true);
    $rows = ktr_discounted_rows((array)$rows,(float)get_post_meta($id,'ktr_global_discount_pct',true));
    if (!$number || !ktr_valid_date($date) || !ktr_valid_date($service) || !is_array($rows) || !$rows) throw new RuntimeException('Rechnungsdaten unvollständig.');
    if (empty($sender['name']) || empty($recipient['name'])) throw new RuntimeException('Absender- und Empfängername erforderlich.');
    [$ss,$sp,$sc,$sco] = ktr_xml_address($sender['street'] ?? '', $sender['zipcity'] ?? '');
    [$rs,$rp,$rc,$rco] = ktr_xml_recipient_address($recipient);
    // Stable, non-official seller identifier (BT-29). For existing immutable snapshots,
    // derive it deterministically from the tax number; never invent a VAT ID.
    $sellerIdentifier = trim((string)($sender['seller_identifier'] ?? ''));
    if ($sellerIdentifier === '') {
        $sellerTax = trim((string)($sender['tax_number'] ?? ''));
        $legacyTax = trim((string)($sender['taxid'] ?? ''));
        if ($sellerTax === '' && preg_match('/^[0-9\/\-\s]{8,20}$/', $legacyTax)) $sellerTax = $legacyTax;
        if ($sellerTax !== '') $sellerIdentifier = 'SELLER-' . preg_replace('/\D+/', '', $sellerTax);
    }
    if ($sellerIdentifier !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]{2,63}$/', $sellerIdentifier)) {
        throw new RuntimeException('Verkäuferkennung ist ungültig (3–64 Zeichen, Buchstaben, Ziffern, Punkt, Bindestrich oder Unterstrich).');
    }
    $doc = \horstoeko\zugferd\quick\ZugferdQuickDescriptor::doCreateNew();
    $doc->doCreateInvoice($number, new DateTime($date), 'EUR');
    $doc->doSetSeller((string)$sender['name'], $sp, $sc, $ss, $sco, $sellerIdentifier !== '' ? $sellerIdentifier : null);
    $doc->doSetBuyer((string)$recipient['name'], $rp, $rc, $rs, $rco);
    $doc->doSetSupplyChainEvent(new DateTime($service));
    if (!empty($sender['email'])) $doc->doSetSellerElectronicCommunication((string)$sender['email']);
    if (!empty($recipient['email'])) $doc->doSetBuyerElectronicCommunication((string)$recipient['email']);
    if (!empty($sender['iban'])) $doc->doSetPaymentMeansForCreditTransfer(true, preg_replace('/\s+/', '', (string)$sender['iban']), (string)(!empty($sender['account_holder']) ? $sender['account_holder'] : $sender['name']), null, (string)($sender['bic'] ?? ''));
    // QuickDescriptor forwards arguments directly to addDocumentSellerTaxRegistration(type, identifier).
    // Never pass the identifier as schemeID: the old version reversed these arguments.
    $taxNumber = trim((string)($sender['tax_number'] ?? ''));
    $vatId = strtoupper(trim((string)($sender['vat_id'] ?? '')));
    // Backward-compatible handling for immutable invoice snapshots using the old combined field.
    $legacy = trim((string)($sender['taxid'] ?? ''));
    if ($legacy !== '' && $taxNumber === '' && $vatId === '') {
        if (preg_match('/^DE[0-9]{9}$/i', $legacy)) $vatId = strtoupper($legacy);
        elseif (preg_match('/^[0-9\/\-\s]{8,20}$/', $legacy)) $taxNumber = $legacy;
        else throw new RuntimeException('Die alte Steuerkennung ist nicht eindeutig. Bitte eine Rechnung mit korrigiertem Absenderprofil neu erstellen.');
    }
    if ($taxNumber !== '') {
        if (!preg_match('/^[0-9\/\-\s]{8,20}$/', $taxNumber)) throw new RuntimeException('Steuernummer im Rechnungs-Snapshot ist ungültig.');
        $doc->doAddSellerTaxRegistration('FC', $taxNumber);
    }
    if ($vatId !== '') {
        if (!preg_match('/^DE[0-9]{9}$/', $vatId)) throw new RuntimeException('USt-IdNr. im Rechnungs-Snapshot ist ungültig.');
        $doc->doAddSellerTaxRegistration('VA', $vatId);
    }
    if ($taxNumber === '' && $vatId === '') throw new RuntimeException('Für den EN16931-Export fehlt die Steuernummer oder USt-IdNr. im Rechnungs-Snapshot.');
    $paid = get_post_meta($id, 'ktr_already_paid', true)==='1';
    $due = $paid ? '' : trim((string)get_post_meta($id, 'ktr_due_date', true));
    $note = trim((string)get_post_meta($id, 'ktr_note', true));
    $skontoPct = (float)get_post_meta($id, 'ktr_skonto_pct', true);
    $skontoDays = (int)get_post_meta($id, 'ktr_skonto_days', true);
    if ($paid) { $skontoPct=0; $skontoDays=0; }
    if ($skontoPct > 0 && $skontoDays > 0) {
        if ($skontoPct > 100 || $skontoDays > 365) throw new RuntimeException('Ungültige Skontobedingungen.');
        $invoiceDate = (string)get_post_meta($id, 'ktr_date', true);
        if (!ktr_valid_date($invoiceDate)) throw new RuntimeException('Rechnungsdatum für Skonto ungültig.');
        $skontoDate = (new DateTimeImmutable($invoiceDate))->modify('+' . $skontoDays . ' days');
        if ($due !== '' && $skontoDate->format('Y-m-d') > $due) throw new RuntimeException('Skontofrist liegt nach Fälligkeit.');
        $skontoText = 'Bei Zahlung bis zum ' . $skontoDate->format('d.m.Y') . ' ' . number_format($skontoPct, 2, ',', '.') . ' % Skonto auf den Rechnungsbetrag.';
        $note = $note !== '' ? ($note . ' ' . $skontoText) : $skontoText;
    }

    if ($due !== '' && !ktr_valid_date($due)) throw new RuntimeException('Fälligkeitsdatum ist ungültig.');
    if ($paid) $note = trim('Bereits vollständig bezahlt. ' . $note);
    if ($due !== '' || $note !== '') {
        $doc->doSetPaymentTerms($note !== '' ? $note : ('Bitte überweisen Sie den Rechnungsbetrag bis zum ' . (new DateTimeImmutable($due))->format('d.m.Y') . '.'), $due !== '' ? new DateTime($due) : null);
    }
    // Reject malformed tax data before invoking the ZUGFeRD library.
    ktr_tax_preflight($rows);
    $reasons = [];
    foreach ($rows as $i=>$r) {
        $rate = (string)($r['rate'] ?? '');
        $tax = match($rate) {
            '19' => ['S',19.0], '7'=>['S',7.0],
            'small'=>['E',0.0], 'exempt'=>['E',0.0],
            '0'=>['Z',0.0], default=>null
        };
        if ($tax === null) throw new RuntimeException('Unbekannte Steuerkategorie in Position '.($i+1));
        if ($rate === 'small') $reasons['E|small'] = 'Umsatzsteuerbefreiung nach § 19 UStG (Kleinunternehmerregelung)';
        if ($rate === 'exempt') $reasons['E|exempt'] = 'Umsatzsteuerbefreiung nach § 4 Nr. 20 UStG';
        if ((float)($r['qty'] ?? 0) <= 0 || (float)($r['price'] ?? -1) < 0 || trim((string)($r['description'] ?? '')) === '') throw new RuntimeException('Ungültige Position '.($i+1));
        $discount=(float)($r['discount_amount']??0);
        if($discount>0)$doc->doAddTradeLineItemWithDiscount((string)($i+1),(string)$r['description'],(float)$r['price'],$discount,'Vereinbarter Rabatt',(float)$r['qty'],'C62',$tax[0],'VAT',$tax[1]);
        else $doc->doAddTradeLineItem((string)($i+1), (string)$r['description'], (float)$r['price'], (float)$r['qty'], 'C62', 0.0, '', $tax[0], 'VAT', $tax[1]);
        // BT-127: distinguish the legal exemption basis on each individual line.
        if ($rate === 'small') $doc->doSetDocumentPositionNote('Steuerfrei nach § 19 UStG (Kleinunternehmerregelung).');
        if ($rate === 'exempt') $doc->doSetDocumentPositionNote('Steuerfrei nach § 4 Nr. 20 UStG, sofern die gesetzlichen Voraussetzungen vorliegen.');
    }
    // EN 16931 aggregates E/0% into one VAT breakdown (BG-23). The distinct
    // statutory grounds are preserved in each line note (BT-127). The shared
    // exemption reason (BT-120) names both legal bases when both occur.
    if ($reasons) {
        $reason = implode('; ', array_values($reasons));
        $doc->doSetVatExemptionReason('E', 'VAT', 0.0, '', $reason);
    }
    $xml = $doc->getContent();
    if (!$xml || !str_contains($xml, 'CrossIndustryInvoice')) throw new RuntimeException('XML-Erzeugung fehlgeschlagen.');
    return $xml;
}
