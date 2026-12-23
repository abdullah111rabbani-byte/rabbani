<?php
declare(strict_types=1);

/**
 * Render the Golden Stitch & Fabric bespoke monogram logo (uploaded image or crisp inline SVG).
 */
function render_brand_logo(int $size = 40, string $extraClass = ''): string
{
    $settings = get_settings();
    $logoPath = trim((string)($settings['logo_path'] ?? ''));

    if ($logoPath !== '' && !str_contains($logoPath, '..')) {
        $fullPath = APP_ROOT . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $logoPath), DIRECTORY_SEPARATOR);
        if (is_file($fullPath)) {
            $src = url(ltrim($logoPath, '/'));
            return '<img src="' . e($src) . '" alt="' . e($settings['business_name']) . ' Logo" '
                . 'class="gs-logo-img ' . e($extraClass) . '" '
                . 'style="width:' . $size . 'px;height:' . $size . 'px;object-fit:contain;border-radius:10px;">';
        }
    }

    // Crisp bespoke GS monogram emblem (black + antique gold)
    $s = (int)$size;
    return '<svg class="gs-logo-svg ' . e($extraClass) . '" width="' . $s . '" height="' . $s . '" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Golden Stitch &amp; Fabric Logo">'
        . '<defs>'
        . '<linearGradient id="gsGoldGrad" x1="6" y1="4" x2="58" y2="60" gradientUnits="userSpaceOnUse">'
        . '<stop offset="0%" stop-color="#F6E299"/>'
        . '<stop offset="50%" stop-color="#D4AF37"/>'
        . '<stop offset="100%" stop-color="#9A781A"/>'
        . '</linearGradient>'
        . '</defs>'
        . '<rect x="2" y="2" width="60" height="60" rx="14" fill="#0D0F13" stroke="url(#gsGoldGrad)" stroke-width="2.5"/>'
        . '<rect x="7" y="7" width="50" height="50" rx="10" fill="none" stroke="url(#gsGoldGrad)" stroke-width="1" stroke-dasharray="3 3" opacity="0.55"/>'
        . '<text x="32" y="39" text-anchor="middle" font-family="Playfair Display, Georgia, serif" font-size="24" font-weight="700" letter-spacing="-1" fill="url(#gsGoldGrad)">GS</text>'
        . '<path d="M19 46 L45 46" stroke="url(#gsGoldGrad)" stroke-width="1.2" opacity="0.75"/>'
        . '<circle cx="32" cy="46" r="2" fill="#F6E299"/>'
        . '</svg>';
}
