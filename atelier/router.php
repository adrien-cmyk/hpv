<?php
/** Routeur du serveur local (php -S) : remplace les .htaccess d'Apache.
 *  data/ (mot de passe, historique) n'est jamais servi. */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
if (str_starts_with($path, '/data/') || $path === '/data') {
    http_response_code(403); exit('Interdit.');
}
if (str_starts_with($path, '/atelier/')) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}
return false; // fichier statique ou script PHP : servi tel quel
