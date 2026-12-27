<?php
// Vorlage: als mail.local.php neben diese Datei kopieren und ausfüllen (mail.local.php kommt nie ins Repo)
return [
    'transport'       => 'smtp',
    'smtp_host'       => 'mxe9d1.netcup.net',
    'smtp_port'       => 587,
    'smtp_encryption' => 'tls',
    'smtp_username'   => 'noreply@example.de',
    'smtp_password'   => '',
    'from_email'      => 'noreply@example.de',
    'from_name'       => 'Blankiball Turnier',
    'to_email'        => 'kummerkasten@blankiball.de',     // Kontaktformular
    'notify_email'    => 'kummerkasten@blankiball.de',     // Team-Anmeldungen
];
