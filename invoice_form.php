<?php
/**
 * Optional: Form to fill invoice data; on submit opens invoice.php in new tab for preview/print.
 */
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Invoice – Fill details</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 560px; margin: 20px auto; padding: 0 12px; }
        h1 { font-size: 18px; }
        label { display: block; margin-top: 10px; font-weight: bold; }
        input, select, textarea { width: 100%; padding: 6px 8px; margin-top: 2px; }
        textarea { min-height: 60px; resize: vertical; }
        .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        button { margin-top: 16px; padding: 8px 16px; cursor: pointer; background: #2563eb; color: #fff; border: none; border-radius: 4px; }
        button:hover { background: #1d4ed8; }
    
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <h1>Tax Invoice – Enter details</h1>
    <p>Submit to open the invoice in a new tab. Use &quot;Print / Save as PDF&quot; there.</p>

    <form action="invoice.php" method="post" target="_blank">
        <fieldset>
            <legend>Invoice &amp; date</legend>
            <label>Invoice No. <input type="text" name="invoice_no" required placeholder="e.g. BILL-APT17727059714860M3E9"></label>
            <label>Invoice date <input type="date" name="invoice_date" value="<?php echo date('Y-m-d'); ?>"></label>
        </fieldset>

        <fieldset>
            <legend>Bill to (patient/customer)</legend>
            <label>Name <input type="text" name="patient_name" required placeholder="e.g. Dhanush"></label>
            <label>Patient ID (optional) <input type="text" name="patient_id" placeholder="e.g. CSS20264NA9UU0"></label>
            <label>Address <input type="text" name="patient_address" placeholder="Street, area"></label>
            <label>City <input type="text" name="patient_city" placeholder="e.g. Bangalore"></label>
            <label>Patient / buyer type <select name="patient_type">
                <option value="">Normal (taxable)</option>
                <option value="REFERRAL">REFERRAL (₹0, N/A words)</option>
            </select></label>
        </fieldset>

        <fieldset>
            <legend>Amounts &amp; service</legend>
            <label>Taxable amount (₹) <input type="number" name="amount" value="500" min="0" step="0.01" placeholder="e.g. 500"></label>
            <div class="row2">
                <label>CGST % <input type="number" name="cgst_rate" value="5" min="0" max="100" step="0.01"></label>
                <label>SGST % <input type="number" name="sgst_rate" value="5" min="0" max="100" step="0.01"></label>
            </div>
            <label>Description <input type="text" name="description" value="Physiotherapy / Strength & Conditioning Sessions" placeholder="Service description"></label>
            <label>HSN/SAC <input type="text" name="hsn_sac" value="9993" placeholder="e.g. 9993"></label>
        </fieldset>

        <fieldset>
            <legend>Payment</legend>
            <label>Payment mode <select name="payment_mode">
                <option value="Auto-Paid">Auto-Paid</option>
                <option value="Cash">Cash</option>
                <option value="UPI">UPI</option>
                <option value="Online">Online</option>
                <option value="Card">Card</option>
                <option value="Other">Other</option>
            </select></label>
            <label>UTR / Reference (optional; for UPI/Online, last 5 shown on invoice) <input type="text" name="utr" placeholder="e.g. 123456789012"></label>
        </fieldset>

        <fieldset>
            <legend>Bank details (optional)</legend>
            <label>Multi-line bank details <textarea name="company_bank_details" placeholder="Leave blank to use default from config. Or paste: A/c Holder, Bank, A/c No., IFS Code...">A/c Holder's Name: Six Sports & Business Solutions INC
Bank Name: Canara Bank
A/c No.: 0284201007444
Branch & IFS Code: CNRB0000444</textarea></label>
        </fieldset>

        <button type="submit">Generate invoice (open in new tab)</button>
    </form>
</body>
</html>

