<?php
/**
 * Number to words (rupees) for invoice.
 * @param int|float $n Amount in rupees (integer part used for words).
 * @return string e.g. "FIVE HUNDRED FIFTY RUPEES ONLY"
 */
function invoice_number_to_words($n) {
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
             'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $num = (int) round(abs($n));
    if ($num === 0) {
        return 'Zero Rupees Only';
    }
    $upTo99 = function($x) use ($ones, $tens) {
        if ($x < 20) return $ones[$x];
        return trim(($tens[(int)($x/10)] . ' ' . $ones[$x % 10]));
    };
    $upTo999 = function($x) use ($upTo99) {
        if ($x < 100) return $upTo99($x);
        return trim($ones[(int)($x/100)] . ' Hundred ' . $upTo99($x % 100));
    };
    if ($num < 1000) {
        return strtoupper($upTo999($num) . ' Rupees Only');
    }
    if ($num < 100000) {
        return strtoupper(trim($upTo999((int)($num/1000)) . ' Thousand ' . $upTo999($num % 1000)) . ' Rupees Only');
    }
    if ($num < 10000000) {
        $lakh = (int)($num/100000);
        $rest = $num % 100000;
        $th = (int)($rest/1000);
        $part = $upTo999($lakh) . ' Lakh ';
        if ($th) $part .= $upTo999($th) . ' Thousand ';
        $part .= $upTo999($rest % 1000);
        return strtoupper(trim($part) . ' Rupees Only');
    }
    return strtoupper((string)$num . ' Rupees Only');
}
