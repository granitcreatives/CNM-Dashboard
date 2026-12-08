<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use CNM\Dashboard\Services\Reporting\AdminReportingService;
use wpdb;

/**
 * GSTR-1 / GSTR-3B Ready GST Report Generator (A06).
 * Computes net taxable value, CGST, SGST, and IGST across Tax Invoices minus Credit Notes.
 */
class GstReportService
{
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public function generateReport(string $fromDate = '', string $toDate = ''): array
    {
        $tInv = $this->wpdb->prefix . 'cnm_gst_invoices';
        $supplier = GstInvoiceService::getSupplierProfile();
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tInv)) !== $tInv) {
            return [
                'supplier'        => $supplier,
                'period'          => ['from' => $fromDate, 'to' => $toDate],
                'summary'         => ['gross_taxable_paise' => 0, 'credit_note_taxable_paise' => 0, 'net_taxable_paise' => 0, 'net_cgst_paise' => 0, 'net_sgst_paise' => 0, 'net_igst_paise' => 0, 'net_total_paise' => 0, 'invoice_count' => 0, 'credit_note_count' => 0],
                'hsn_sac_summary' => [],
                'documents'       => [],
            ];
        }

        $where = ['1=1'];
        $params = [];
        if ($fromDate !== '' && strtotime($fromDate) !== false) {
            $where[] = 'issued_at >= %s';
            $params[] = gmdate('Y-m-d 00:00:00', strtotime($fromDate));
        }
        if ($toDate !== '' && strtotime($toDate) !== false) {
            $where[] = 'issued_at <= %s';
            $params[] = gmdate('Y-m-d 23:59:59', strtotime($toDate));
        }
        $whereSql = implode(' AND ', $where);

        $rows = empty($params)
            ? $this->wpdb->get_results("SELECT * FROM `{$tInv}` WHERE {$whereSql} ORDER BY issued_at DESC, id DESC LIMIT 5000", ARRAY_A)
            : $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM `{$tInv}` WHERE {$whereSql} ORDER BY issued_at DESC, id DESC LIMIT 5000", ...$params), ARRAY_A);
        $rows = $rows ?: [];

        $summary = [
            'invoice_count'             => 0,
            'credit_note_count'         => 0,
            'gross_taxable_paise'       => 0,
            'credit_note_taxable_paise' => 0,
            'net_taxable_paise'         => 0,
            'net_cgst_paise'            => 0,
            'net_sgst_paise'            => 0,
            'net_igst_paise'            => 0,
            'net_total_paise'           => 0,
        ];
        $sacMap = [];
        $docs = [];

        foreach ($rows as $r) {
            $isCredit = (($r['document_type'] ?? 'tax_invoice') === 'credit_note');
            $sign = $isCredit ? -1 : 1;
            $taxable = (int) ($r['taxable_paise'] ?? 0);
            $cgst = (int) ($r['cgst_paise'] ?? 0);
            $sgst = (int) ($r['sgst_paise'] ?? 0);
            $igst = (int) ($r['igst_paise'] ?? 0);
            $total = (int) ($r['total_paise'] ?? 0);

            if ($isCredit) {
                $summary['credit_note_count']++;
                $summary['credit_note_taxable_paise'] += $taxable;
            } else {
                $summary['invoice_count']++;
                $summary['gross_taxable_paise'] += $taxable;
            }

            $summary['net_taxable_paise'] += ($sign * $taxable);
            $summary['net_cgst_paise'] += ($sign * $cgst);
            $summary['net_sgst_paise'] += ($sign * $sgst);
            $summary['net_igst_paise'] += ($sign * $igst);
            $summary['net_total_paise'] += ($sign * $total);

            $sac = (string) ($r['sac_code'] ?: GstInvoiceService::DEFAULT_SAC_CODE);
            if (!isset($sacMap[$sac])) {
                $sacMap[$sac] = [
                    'sac_code'          => $sac,
                    'gst_rate_pct'      => ((int) ($r['gst_rate_bps'] ?? 1800)) / 100,
                    'net_taxable_paise' => 0,
                    'net_cgst_paise'    => 0,
                    'net_sgst_paise'    => 0,
                    'net_igst_paise'    => 0,
                    'net_total_paise'   => 0,
                ];
            }
            $sacMap[$sac]['net_taxable_paise'] += ($sign * $taxable);
            $sacMap[$sac]['net_cgst_paise'] += ($sign * $cgst);
            $sacMap[$sac]['net_sgst_paise'] += ($sign * $sgst);
            $sacMap[$sac]['net_igst_paise'] += ($sign * $igst);
            $sacMap[$sac]['net_total_paise'] += ($sign * $total);

            $buyerState = (string) ($r['buyer_state'] ?? '');
            $docs[] = [
                'document_number'          => (string) ($r['invoice_number'] ?? ''),
                'document_type'            => (string) ($r['document_type'] ?? 'tax_invoice'),
                'order_number'             => (string) ($r['order_number'] ?? ''),
                'issued_at'                => (string) ($r['issued_at'] ?? ''),
                'buyer_name'               => (string) ($r['buyer_name'] ?? ''),
                'buyer_gstin'              => (string) ($r['buyer_gstin'] ?? ''),
                'place_of_supply'          => GstInvoiceService::getStateCode($buyerState) . '-' . $buyerState,
                'supply_type'              => !empty($r['buyer_gstin']) ? 'B2B' : 'B2C',
                'sac_code'                 => $sac,
                'gst_rate_pct'             => ((int) ($r['gst_rate_bps'] ?? 1800)) / 100,
                'taxable_inr'              => number_format(($sign * $taxable) / 100, 2, '.', ''),
                'cgst_inr'                 => number_format(($sign * $cgst) / 100, 2, '.', ''),
                'sgst_inr'                 => number_format(($sign * $sgst) / 100, 2, '.', ''),
                'igst_inr'                 => number_format(($sign * $igst) / 100, 2, '.', ''),
                'total_inr'                => number_format(($sign * $total) / 100, 2, '.', ''),
                'reference_invoice_number' => (string) ($r['reference_invoice_number'] ?? ''),
            ];
        }

        return [
            'supplier'        => $supplier,
            'period'          => ['from' => $fromDate, 'to' => $toDate],
            'summary'         => $summary,
            'hsn_sac_summary' => array_values($sacMap),
            'documents'       => $docs,
        ];
    }

    public function renderCsv(array $report): string
    {
        $headers = [
            'Document Number',
            'Document Type',
            'Order Number',
            'Issued At (UTC)',
            'Supply Type',
            'Buyer Name',
            'Buyer GSTIN',
            'Place Of Supply',
            'SAC Code',
            'GST Rate %',
            'Taxable Value (INR)',
            'CGST (INR)',
            'SGST (INR)',
            'IGST (INR)',
            'Invoice Total (INR)',
            'Ref Original Invoice',
        ];
        $rows = [];
        foreach ($report['documents'] ?? [] as $d) {
            $rows[] = [
                $d['document_number'] ?? '',
                $d['document_type'] ?? '',
                $d['order_number'] ?? '',
                $d['issued_at'] ?? '',
                $d['supply_type'] ?? '',
                $d['buyer_name'] ?? '',
                $d['buyer_gstin'] ?? '',
                $d['place_of_supply'] ?? '',
                $d['sac_code'] ?? '',
                $d['gst_rate_pct'] ?? 18,
                $d['taxable_inr'] ?? '0.00',
                $d['cgst_inr'] ?? '0.00',
                $d['sgst_inr'] ?? '0.00',
                $d['igst_inr'] ?? '0.00',
                $d['total_inr'] ?? '0.00',
                $d['reference_invoice_number'] ?? '',
            ];
        }
        return AdminReportingService::buildCsvString($headers, $rows);
    }
}
