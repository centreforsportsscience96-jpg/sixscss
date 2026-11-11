<?php
/**
 * Server-side PDF for internship certificate (email attachment). Uses Dompdf when vendor/autoload.php exists.
 * Run `composer install` in the project root to install dompdf/dompdf.
 *
 * @param array $data Merged certificate display data (same as internship_cert_render_email_html).
 * @return string|null Path to a temporary .pdf file, or null if Dompdf is missing or generation failed.
 */
function internship_cert_generate_pdf_temp_file(array $data): ?string {
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_readable($autoload)) {
        return null;
    }
    require_once $autoload;
    if (!class_exists(\Dompdf\Dompdf::class)) {
        return null;
    }

    if (!function_exists('internship_cert_render_email_html')) {
        require_once __DIR__ . '/internship_certificate_render.php';
    }

    $inner = internship_cert_render_email_html($data, [
        'fragment_only' => true,
        'include_automated_footer' => false,
        'include_bottom_watermark_repeat' => false,
    ]);

    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<style>'
        . 'body{margin:0;padding:0;background:#d1d5db;}'
        . 'table { border-collapse: collapse; }'
        . '* { font-family: DejaVu Serif, Georgia, "Times New Roman", serif; }'
        . '</style></head>'
        . '<body><div style="padding:10px 8px;display:inline-block;">' . $inner . '</div></body></html>';

    try {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Serif');
        $options->set('isFontSubsettingEnabled', true);

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('letter', 'landscape');
        $dompdf->render();
        $pdf = $dompdf->output();
    } catch (\Throwable $e) {
        error_log('internship_cert_generate_pdf_temp_file: ' . $e->getMessage());
        return null;
    }

    if ($pdf === '' || $pdf === false) {
        return null;
    }

    $dir = sys_get_temp_dir();
    $path = $dir . DIRECTORY_SEPARATOR . 'ilm_cert_' . bin2hex(random_bytes(12)) . '.pdf';
    if (file_put_contents($path, $pdf) === false) {
        return null;
    }

    return $path;
}
