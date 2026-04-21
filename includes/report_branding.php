<?php
/**
 * Shared assets for specialist-generated reports (print/PDF preview).
 * Logo: file in uploads/report_branding. Header, footer, watermark: plain text in config.json.
 * Configure via IT → Reports Configuration.
 */
declare(strict_types=1);

function report_branding_base_dir(): string
{
    return __DIR__ . '/../uploads/report_branding';
}

function report_branding_config_path(): string
{
    return report_branding_base_dir() . '/config.json';
}

function report_branding_defaults(): array
{
    return [
        'logo' => '',
        'header' => '',
        'footer' => '',
        'watermark' => '',
    ];
}

/** Max characters for manual text fields (header, footer, watermark). */
function report_branding_max_text_len(): int
{
    return 4000;
}

function report_branding_trunc(string $s, int $max): string
{
    if (function_exists('mb_strlen') && mb_strlen($s) > $max) {
        return mb_substr($s, 0, $max);
    }
    if (strlen($s) > $max) {
        return substr($s, 0, $max);
    }
    return $s;
}

function report_branding_ensure_dir(): void
{
    $dir = report_branding_base_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

/**
 * @return array<string, string> logo (filename), header/footer/watermark (plain text), logo_url for web
 */
function report_branding_load(): array
{
    $defaults = report_branding_defaults();
    $path = report_branding_config_path();
    $merged = $defaults;
    if (is_readable($path)) {
        $json = json_decode((string) file_get_contents($path), true);
        if (is_array($json)) {
            $merged = array_merge($defaults, array_intersect_key($json, $defaults));
        }
    }
    $baseDir = report_branding_base_dir();
    $webBase = 'uploads/report_branding/';
    $out = $merged;
    $out['logo_url'] = '';
    $fn = (string) ($merged['logo'] ?? '');
    if ($fn !== '' && is_file($baseDir . '/' . $fn)) {
        $out['logo_url'] = $webBase . $fn;
    }
    foreach (['header', 'footer', 'watermark'] as $k) {
        $out[$k] = (string) ($merged[$k] ?? '');
    }
    return $out;
}

/**
 * @param array<string, string> $config
 */
function report_branding_save_config(array $config): bool
{
    report_branding_ensure_dir();
    $path = report_branding_config_path();
    $merged = array_merge(report_branding_defaults(), array_intersect_key($config, report_branding_defaults()));
    $max = report_branding_max_text_len();
    foreach (['header', 'footer', 'watermark'] as $k) {
        $merged[$k] = report_branding_trunc((string) ($merged[$k] ?? ''), $max);
    }
    return (bool) file_put_contents($path, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/** Allowed MIME types for logo image. */
function report_branding_allowed_mimes(): array
{
    return [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
}

/**
 * @param array{name:string,tmp_name:string,type?:string,error:int} $file
 * @return array{ok:bool, err:string, name?:string}
 */
function report_branding_handle_logo_upload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'err' => ''];
    }
    if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'err' => 'Logo upload failed.'];
    }
    $maxBytes = 5 * 1024 * 1024;
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'err' => 'Logo file too large (max 5 MB).'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'err' => 'Invalid logo upload.'];
    }
    $mime = '';
    if (class_exists('finfo')) {
        $fi = new finfo(FILEINFO_MIME_TYPE);
        $detected = $fi->file($tmp);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
    } elseif (function_exists('mime_content_type')) {
        $detected = @mime_content_type($tmp);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
    }
    if ($mime === '') {
        $mime = (string) ($file['type'] ?? '');
    }
    $allowed = report_branding_allowed_mimes();
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'err' => 'Use PNG, JPEG, GIF, or WebP for the logo.'];
    }
    $ext = $allowed[$mime];
    report_branding_ensure_dir();
    $name = 'logo_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = report_branding_base_dir() . '/' . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'err' => 'Could not save logo file.'];
    }
    return ['ok' => true, 'err' => '', 'name' => $name];
}
