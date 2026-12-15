<?php
/**
 * Atelier — CMS (repris de Villa Tokay, adapté au site HPV : page unique, en local)
 * Socle commun : session, sécurité, résolution de pages, annotation DOM.
 * Zéro base de données : les pages statiques SONT le contenu ;
 * data/atelier/ (hors Git, hors déploiement) porte l'historique et le secret.
 */
declare(strict_types=1);

const ATELIER_VERSION = '1.0';
define('DOCROOT', dirname(__DIR__));
define('DATA_DIR', DOCROOT . '/data/atelier');

// Blocs éditables (ordre de parcours déterministe = identifiants stables)
const EDITABLE_TAGS = ['h1','h2','h3','h4','h5','h6','p','li','blockquote','figcaption'];
// Balises autorisées à l'intérieur d'un bloc édité
const ALLOWED_INLINE = ['a','em','strong','b','i','br','span','small','sup','sub','button'];
const ALLOWED_ATTRS  = ['href','class','target','rel','title','aria-label','type'];

function atelier_boot(): void {
    // jamais d'avertissements PHP dans les sorties (CSV, JSON, pages servies)
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    if (!is_dir(DATA_DIR)) { mkdir(DATA_DIR, 0755, true); }
    $guard = dirname(DATA_DIR) . '/.htaccess';
    if (!file_exists($guard)) { file_put_contents($guard, "Require all denied\n"); }
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>isset($_SERVER['HTTPS'])]);
    session_name('ATELIERSESS');
    session_start();
}

function pass_file(): string { return DATA_DIR . '/pass.hash'; }
function has_password(): bool { return is_file(pass_file()); }
function is_logged_in(): bool { return !empty($_SESSION['atelier_ok']); }

function require_login(): void {
    if (!is_logged_in()) { header('Location: index.php'); exit; }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function check_csrf(?string $t): bool {
    return is_string($t) && hash_equals($_SESSION['csrf'] ?? '', $t);
}

/** Chemin de page ("/", "/fr/kai-the-spice-table/") → fichier index.html, ou null. */
function resolve_page(string $p): ?string {
    $p = '/' . trim($p, '/');
    if ($p !== '/') { $p .= '/'; }
    if (preg_match('#\.\.|//+#', substr($p,1))) { return null; }
    $file = DOCROOT . rtrim($p, '/') . '/index.html';
    if ($p === '/') { $file = DOCROOT . '/index.html'; }
    $real = realpath($file);
    if ($real === false) { return null; }
    if (!str_starts_with($real, realpath(DOCROOT) . DIRECTORY_SEPARATOR)
        && $real !== realpath(DOCROOT) . DIRECTORY_SEPARATOR . 'index.html') { return null; }
    foreach (['/atelier/','/assets/','/data/','/wp-content/'] as $forbidden) {
        if (str_starts_with($p, $forbidden)) { return null; }
    }
    return $real;
}

function load_dom(string $html): \Dom\HTMLDocument {
    return \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
}

/** Feuille de texte : du texte direct, et uniquement de la décoration en ligne
 *  à l'intérieur — un bandeau <div>, un kicker <span>, un titre de colonne… */
function is_text_leaf(\Dom\Element $el): bool {
    $hasText = false;
    foreach ($el->childNodes as $c) {
        if ($c instanceof \Dom\Text && trim($c->textContent) !== '') { $hasText = true; }
        elseif ($c instanceof \Dom\Element) {
            if (!in_array(strtolower($c->tagName),
                ['a','span','em','strong','b','i','u','small','br','sup','sub','mark','code','abbr','time','cite','img','svg','button'], true)) {
                return false;
            }
        }
    }
    return $hasText;
}

/** Parcours déterministe : numérote les blocs éditables (hors nav/script). */
function editable_nodes(\Dom\HTMLDocument $doc): array {
    $nodes = []; $i = 0;
    $walk = function($el) use (&$walk, &$nodes, &$i) {
        foreach ($el->childNodes as $child) {
            if (!($child instanceof \Dom\Element)) { continue; }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script','style','svg','template'], true)) { continue; }
            // balises classiques, OU n'importe quelle feuille de texte
            // (sauf <a>, qui a sa propre feuille d'édition libellé + URL)
            if (in_array($tag, EDITABLE_TAGS, true)
                || ($tag !== 'a' && $tag !== 'nav' && is_text_leaf($child))) {
                $nodes[$i] = $child; $i++;
                if ($tag === 'li') { $walk($child); } // listes imbriquées
                continue; // pas de blocs dans un bloc (sauf li)
            }
            $walk($child);
        }
    };
    if ($doc->body) { $walk($doc->body); }
    return $nodes;
}

/** Nettoie un fragment HTML soumis : balises inline whitelistees uniquement. */
function sanitize_fragment(string $html): string {
    $doc = \Dom\HTMLDocument::createFromString(
        '<!doctype html><html><body><div id="__w">' . $html . '</div></body></html>',
        LIBXML_NOERROR);
    $wrap = $doc->getElementById('__w');
    $clean = function($el) use (&$clean, $doc) {
        foreach (iterator_to_array($el->childNodes) as $child) {
            if ($child instanceof \Dom\Element) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script','style','iframe','object','embed','form'], true)) {
                    $el->removeChild($child);   // dangereux : supprimé avec son contenu
                    continue;
                }
                if (!in_array($tag, ALLOWED_INLINE, true)) {
                    // déballer : garder le texte/enfants, jeter la balise
                    while ($child->firstChild) { $el->insertBefore($child->firstChild, $child); }
                    $el->removeChild($child);
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $ok = in_array(strtolower($attr->name), ALLOWED_ATTRS, true)
                          && !preg_match('/^\s*javascript:/i', $attr->value);
                    if (!$ok) { $child->removeAttribute($attr->name); }
                }
                $clean($child);
            } elseif (!($child instanceof \Dom\Text)) {
                $el->removeChild($child); // commentaires, CDATA…
            }
        }
    };
    $clean($wrap);
    $out = '';
    foreach ($wrap->childNodes as $c) { $out .= $doc->saveHtml($c); }
    return $out;
}

/** Métadonnées rapides d'une page (titre) sans parser tout le fichier. */
function page_title(string $file): string {
    $head = (string)file_get_contents($file, false, null, 0, 4096);
    return preg_match('#<title>([^<]*)#', $head, $m) ? trim(html_entity_decode($m[1])) : '';
}

/** Numérotation déterministe des <img> du body (même ordre pour edit & save). */
function image_nodes(\Dom\HTMLDocument $doc): array {
    $out = [];
    if ($doc->body) {
        foreach ($doc->body->querySelectorAll('img') as $i => $img) { $out[$i] = $img; }
    }
    return $out;
}

/** Numérotation déterministe des <video> du body. */
function video_nodes(\Dom\HTMLDocument $doc): array {
    $out = [];
    if ($doc->body) {
        foreach ($doc->body->querySelectorAll('video') as $i => $v) { $out[$i] = $v; }
    }
    return $out;
}

/** Numérotation déterministe des <a> du body. */
function link_nodes(\Dom\HTMLDocument $doc): array {
    $out = [];
    if ($doc->body) {
        foreach ($doc->body->querySelectorAll('a[href]') as $i => $a) { $out[$i] = $a; }
    }
    return $out;
}

/** Blocs structurels : enfants directs du body, en DÉPLIANT <main> (les sections
 *  y vivent — sans ça, <main> entier compte pour un bloc et la hero « saute »
 *  toutes les sections d'un coup). nav exclu (fixe, pas un bloc de contenu). */
function section_nodes(\Dom\HTMLDocument $doc): array {
    $out = []; $i = 0;
    if (!$doc->body) { return $out; }
    $collect = function($parent) use (&$collect, &$out, &$i) {
        foreach ($parent->childNodes as $child) {
            if (!($child instanceof \Dom\Element)) { continue; }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script','style'], true)) { continue; }
            if ($tag === 'main') { $collect($child); continue; }
            $out[$i++] = $child;
        }
    };
    $collect($doc->body);
    return $out;
}

/** Signature d'un élément : balise + première classe (les « frères de même nature »). */
function node_signature(\Dom\Element $el): string {
    $cls = explode(' ', trim((string)$el->getAttribute('class')))[0] ?? '';
    return strtolower($el->tagName) . '.' . $cls;
}

/** Balises de TEXTE : jamais des items — on manipule la maquette, pas la phrase.
 *  Exception : un <a> qui contient une image est une tuile visuelle, pas un lien texte. */
const INLINE_TAGS = ['a','span','em','strong','b','i','u','small','br','sup','sub','label','abbr','time','cite','mark','code'];
function is_item_candidate(\Dom\Element $c): bool {
    $tag = strtolower($c->tagName);
    if (!in_array($tag, INLINE_TAGS, true)) { return true; }
    return $tag === 'a' && $c->querySelector('img,picture,svg,figure') !== null;
}

/** Items d'un bloc : descendants VISUELS ayant ≥1 frère de même signature
 *  (images d'une galerie, cartes, lignes…). Parcours déterministe. */
function item_nodes(\Dom\Element $section): array {
    $out = [];
    $walk = function($parent) use (&$walk, &$out) {
        $kids = []; $counts = [];
        foreach ($parent->childNodes as $c) {
            if ($c instanceof \Dom\Element && !in_array(strtolower($c->tagName), ['script','style'], true)) {
                $kids[] = $c;
                if (is_item_candidate($c)) { $sig = node_signature($c); $counts[$sig] = ($counts[$sig] ?? 0) + 1; }
            }
        }
        foreach ($kids as $c) {
            $cand = is_item_candidate($c);
            if ($cand && ($counts[node_signature($c)] ?? 0) >= 2) { $out[] = $c; }
            if ($cand) { $walk($c); }   // on ne fouille pas l'intérieur d'un lien texte
        }
    };
    $walk($section);
    return $out;
}

/** Frère adjacent de même signature (en sautant les éléments d'autre nature). */
function sibling_same(\Dom\Element $node, string $dir): ?\Dom\Element {
    $s = $dir === 'prev' ? $node->previousElementSibling : $node->nextElementSibling;
    while ($s) {
        if (node_signature($s) === node_signature($node)) { return $s; }
        $s = $dir === 'prev' ? $s->previousElementSibling : $s->nextElementSibling;
    }
    return null;
}

/** Blocs partagés par nature — les seuls propagables à toutes les pages. */
function is_shared_block(\Dom\Element $el): bool {
    $tag = strtolower($el->tagName);
    if (in_array($tag, ['footer','nav'], true)) { return true; }
    if ((string)$el->getAttribute('id') === 'subbanner') { return true; }
    $cls = explode(' ', trim((string)$el->getAttribute('class')))[0] ?? '';
    return in_array($cls, ['logo-fixed','book-fixed'], true);
}

/** Libellés humains du journal des versions. */
function op_label(?string $op): string {
    return match ($op) {
        'dup' => 'Bloc dupliqué', 'del' => 'Bloc supprimé',
        'up', 'down' => 'Bloc déplacé', 'insert' => 'Bloc inséré',
        'iup', 'idown' => 'Élément déplacé dans son bloc',
        'idup' => 'Élément dupliqué', 'idel' => 'Élément supprimé',
        'restore' => 'Version restaurée', 'undo' => 'Annulation',
        'publish' => 'Page publiée (indexable + sitemap)',
        'unpublish' => 'Page repassée en brouillon (noindex, hors sitemap)',
        'hreflang' => 'Langues déclinées — liens hreflang mis à jour',
        'ptrash' => 'Page mise à la corbeille', 'prestore' => 'Page restaurée de la corbeille',
        'pdelete' => 'Page supprimée définitivement',
        default => 'Textes / images / liens modifiés',
    };
}

/** Sauvegarde versionnée + écriture atomique d'une page. Retourne le nom du backup. */
function page_write_versioned(string $page, string $file, string $original, \Dom\HTMLDocument $doc, array $logExtra = []): string {
    $slug = trim($page, '/') === '' ? '_home' : str_replace('/', '__', trim($page, '/'));
    $hdir = DATA_DIR . '/history/' . $slug;
    if (!is_dir($hdir)) { mkdir($hdir, 0755, true); }
    // la toute première sauvegarde devient la « version d'origine », jamais purgée
    if (!is_file("$hdir/origin.html")) { file_put_contents("$hdir/origin.html", $original); }
    $stamp = date('Ymd-His') . '-' . substr((string)hrtime(true), -6);
    file_put_contents("$hdir/$stamp.html", $original);
    file_put_contents(DATA_DIR . '/journal.jsonl', json_encode(
        ['ts'=>date('c'),'page'=>$page,'backup'=>"$stamp.html"] + $logExtra,
        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
    $hist = array_filter(glob("$hdir/*.html"), fn($f) => basename($f) !== 'origin.html'); sort($hist);
    foreach (array_slice($hist, 0, max(0, count($hist) - 30)) as $old) { @unlink($old); }
    $tmp = $file . '.atelier-tmp';
    if (file_put_contents($tmp, $doc->saveHtml()) === false || !rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('écriture impossible (droits fichier ?)');
    }
    return "$slug/$stamp.html";
}

// ---------------- Bibliothèque de blocs ----------------
function blocks_dir(): string { $d = DATA_DIR . '/blocks'; if (!is_dir($d)) { mkdir($d, 0755, true); } return $d; }
function blocks_list(): array {
    $out = [];
    foreach (glob(blocks_dir() . '/*.json') as $f) {
        $m = json_decode((string)file_get_contents($f), true);
        if ($m) { $out[] = $m; }
    }
    usort($out, fn($a,$b) => strcmp($b['ts'], $a['ts']));
    return $out;
}

// ---------------- Bibliothèque de médias ----------------
// HPV : les photos ajoutées vivent dans le repo (versionnées et publiées par GitHub Pages).
// URL relative : la page est servie sous /hpv/ sur Pages, à la racine en local.
define('MEDIA_DIR', DOCROOT . '/assets/media');
define('MEDIA_URL', 'assets/media');
const MEDIA_VARIANTS = [480, 1024, 1600];   // largeurs générées automatiquement
const MEDIA_MAX_BYTES = 12 * 1024 * 1024;
const VIDEO_MAX_BYTES = 256 * 1024 * 1024;  // MP4 web (boucle de hero OU film compressé
                                            // via HandBrake « Web Optimized » — jamais un master)

function media_index_file(): string { return DATA_DIR . '/media.json'; }
function media_index(): array {
    $f = media_index_file();
    return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
}
function media_index_save(array $idx): void {
    file_put_contents(media_index_file(),
        json_encode($idx, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}

/** Importe un fichier image OU vidéo MP4 : contrôle, copie datée, variantes. */
function media_import(string $tmp, string $origName, string $alt = ''): array {
    if (!is_uploaded_file($tmp)) { throw new RuntimeException('transfert invalide'); }

    // --- vidéo MP4 ---
    if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) === 'mp4') {
        if (filesize($tmp) > VIDEO_MAX_BYTES) { throw new RuntimeException('vidéo > 256 Mo — c\'est un master, pas une vidéo web : passez-la par HandBrake (préréglage Web 1080p30 + case Web Optimized)'); }
        $mime = (string)@mime_content_type($tmp);
        if (!in_array($mime, ['video/mp4','application/octet-stream',''], true)) {
            throw new RuntimeException('MP4 attendu');
        }
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', pathinfo($origName, PATHINFO_FILENAME)));
        $slug = trim(substr($slug, 0, 60), '-') ?: 'video';
        $dir  = date('Y/m'); $base = MEDIA_DIR . "/$dir";
        if (!is_dir($base)) { mkdir($base, 0755, true); }
        $name = $slug; $n = 1;
        while (file_exists("$base/$name.mp4")) { $name = $slug . '-' . (++$n); }
        move_uploaded_file($tmp, "$base/$name.mp4");
        $entry = ['id'=>bin2hex(random_bytes(6)), 'type'=>'video',
                  'path'=>"$dir/$name.mp4", 'alt'=>$alt, 'w'=>0, 'h'=>0,
                  'bytes'=>filesize("$base/$name.mp4"), 'ts'=>date('c'),
                  'variants'=>[], 'usages'=>null];
        $idx = media_index(); $idx[] = $entry; media_index_save($idx);
        return $entry;
    }

    if (filesize($tmp) > MEDIA_MAX_BYTES) { throw new RuntimeException('fichier > 12 Mo'); }
    $info = getimagesize($tmp);
    if ($info === false) { throw new RuntimeException('pas une image'); }
    [$w, $h, $type] = $info;
    $ext = match ($type) {
        IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp',
        default => throw new RuntimeException('format non géré (JPG, PNG ou WebP)'),
    };
    $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', pathinfo($origName, PATHINFO_FILENAME)));
    $slug = trim(substr($slug, 0, 60), '-') ?: 'image';
    $dir  = date('Y/m');
    $base = MEDIA_DIR . "/$dir";
    if (!is_dir($base)) { mkdir($base, 0755, true); }
    $name = $slug; $n = 1;
    while (file_exists("$base/$name.$ext")) { $name = $slug . '-' . (++$n); }
    move_uploaded_file($tmp, "$base/$name.$ext");

    $src = match ($type) {
        IMAGETYPE_JPEG => imagecreatefromjpeg("$base/$name.$ext"),
        IMAGETYPE_PNG  => imagecreatefrompng("$base/$name.$ext"),
        IMAGETYPE_WEBP => imagecreatefromwebp("$base/$name.$ext"),
    };
    $variants = [];
    if ($src !== false) {
        foreach (MEDIA_VARIANTS as $vw) {
            if ($vw >= $w) { continue; }
            $vh = (int)round($h * $vw / $w);
            $dst = imagecreatetruecolor($vw, $vh);
            imagealphablending($dst, false); imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0,0,0,0, $vw,$vh, $w,$h);
            $vfile = "$base/$name-{$vw}w.webp";
            if (function_exists('imagewebp') && imagewebp($dst, $vfile, 82)) {
                $variants[] = "$dir/$name-{$vw}w.webp";
            }
            imagedestroy($dst);
        }
        imagedestroy($src);
    }
    $entry = [
        'id' => bin2hex(random_bytes(6)), 'type' => 'image',
        'path' => "$dir/$name.$ext", 'alt' => $alt,
        'w' => $w, 'h' => $h, 'bytes' => filesize("$base/$name.$ext"),
        'ts' => date('c'), 'variants' => $variants, 'usages' => null,
    ];
    $idx = media_index(); $idx[] = $entry; media_index_save($idx);
    return $entry;
}

/** URL à insérer dans une page : variante 1600 si dispo, sinon l'original. */
function media_best_src(array $m): string {
    foreach (array_reverse($m['variants']) as $v) {
        if (str_contains($v, '-1600w')) { return MEDIA_URL . '/' . $v; }
    }
    return MEDIA_URL . '/' . $m['path'];
}

/** Compte les pages qui référencent ce média (nom de fichier, toutes variantes). */
function media_scan_usage(array $m): array {
    $needles = [basename($m['path'])];
    foreach ($m['variants'] as $v) { $needles[] = basename($v); }
    $pages = [];
    $rii = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator(DOCROOT, FilesystemIterator::SKIP_DOTS),
        fn($c) => !in_array($c->getFilename(), ['atelier','data','media','wp-content','assets','.git','.github','_deploy'], true)));
    foreach ($rii as $f) {
        if ($f->getFilename() !== 'index.html') { continue; }
        $html = (string)file_get_contents($f->getPathname());
        foreach ($needles as $n) {
            if (str_contains($html, $n)) {
                $rel = substr(dirname($f->getPathname()), strlen(DOCROOT));
                $pages[] = ($rel === '' ? '/' : $rel . '/');
                break;
            }
        }
    }
    return array_values(array_unique($pages));
}

function json_out(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
