# Invoice processing

The [deployed WordPress tool](https://kultur.tools/rechnungen) is behind a sign-in screen. The standalone test uses synthetic invoice lines.

| Source | Responsibility | Dependencies |
|---|---|---|
| `tax-validation.php` | Preflight validation, tax groups and rounded totals. | PHP standard library. |
| `reference/zugferd-xml.php` | Builds structured invoice XML from invoice, seller and recipient data. | Original plugin helpers and the Composer package `horstoeko/zugferd`. |
| `reference/pdf.php` | Produces and streams an invoice PDF in the WordPress environment. | FPDF and original plugin helpers. |

The reference files illustrate the document-generation stages. The available test matrix covers tax preflight. Invoice XML and PDF rendering require the original integration and are not exercised by that matrix.
