<?php
// NUR TESTUMGEBUNG: E-Mails nicht versenden, sondern in /tmp/mails/ ablegen.
add_filter('pre_wp_mail', function ($null, $atts) {
  @mkdir('/tmp/mails');
  file_put_contents('/tmp/mails/' . microtime(true) . '.json', json_encode($atts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
  if (str_contains(implode(',', (array)$atts['to']), 'fehler@')) { do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'Testfehler: Server lehnt ab')); return false; }
  return true;
}, 10, 2);
