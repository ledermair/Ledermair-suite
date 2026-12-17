<?php
/** HTML-Gerüst der App (wird vom Shortcode ausgegeben). Verfügbar: $a (Shortcode-Attribute), $theme */
namespace Ledermair\Ausflugsziele;

if (!defined('ABSPATH')) exit;
$logo = !in_array(strtolower((string)$a['logo']), ['0', 'false', 'nein', 'no'], true);
$footer = !in_array(strtolower((string)$a['footer']), ['0', 'false', 'nein', 'no'], true);
$start = $bereich === 'schule' ? 'touren' : $bereich;
$sub = $bereich === 'schule' ? 'Tirol erFAHREN · Schulausflüge' : ($bereich === 'incentives' ? 'Firmen-Incentives mit Bus' : 'Ausflugsziele mit Bus');
?>
<div id="lma-app" class="lma-app lma-<?= esc_attr($bereich) ?>"<?= $theme !== 'auto' ? ' data-theme="' . esc_attr($theme) . '"' : '' ?>>
<div class="wrap">
  <?php if (ja($a['kopfzeile'])): ?>
  <header class="top<?= $logo ? '' : ' nologo' ?>">
    <?php if ($logo): ?><a class="brand" href="#<?= $start ?>" aria-label="Ledermair Reisen – <?= esc_attr($sub) ?>"><?php readfile(LMA_DIR . 'includes/logo.svg'); ?><span class="sub"><?= esc_html($sub) ?></span></a><?php endif; ?>
    <nav class="tabs" id="nav" aria-label="<?= esc_attr($sub) ?>"></nav>
  </header>
  <?php else: // ab 4.4.0: keine Kopfzeile – nur „← zurück“ bzw. Konto-Links, wenn nötig ?>
  <nav class="unternav" id="nav" aria-label="<?= esc_attr($sub) ?>"></nav>
  <?php endif; ?>
  <div id="app" role="main"><div class="note">Wird geladen …</div></div>
  <?php if ($footer): ?><footer class="foot">Ledermair Reisen · Hotline 05242 66 3 55 · reisen@ledermair.at — Alle Preise sind unverbindliche Schätzungen. Das verbindliche Angebot folgt nach der Anfrage.</footer><?php endif; ?>
</div>
<noscript><p style="padding:16px">Bitte aktivieren Sie JavaScript, um Preise zu berechnen und anzufragen.</p></noscript>
</div>
