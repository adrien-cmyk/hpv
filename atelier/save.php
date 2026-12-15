<?php
/**
 * Atelier — enregistrement : recalcule l'annotation sur le fichier ORIGINAL
 * (même parcours déterministe que edit.php), applique les blocs modifiés
 * (fragments nettoyés), sauvegarde une copie datée dans data/atelier/history/,
 * puis écrit le HTML statique de façon atomique (tmp + rename).
 */
require __DIR__ . '/common.php';
atelier_boot();
if (!is_logged_in()) { json_out(['ok'=>false,'error'=>'session expirée'], 401); }

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) { json_out(['ok'=>false,'error'=>'requête invalide'], 400); }
if (!check_csrf($in['csrf'] ?? null)) { json_out(['ok'=>false,'error'=>'jeton expiré — recharger la page'], 403); }

$page  = (string)($in['page'] ?? '');
$edits = is_array($in['edits'] ?? null) ? $in['edits'] : [];
$imgs  = is_array($in['imgs']  ?? null) ? $in['imgs']  : [];
$links = is_array($in['links'] ?? null) ? $in['links'] : [];
$vids  = is_array($in['vids']  ?? null) ? $in['vids']  : [];
if ($edits === [] && $imgs === [] && $links === [] && $vids === []) { json_out(['ok'=>false,'error'=>'aucune modification'], 400); }
if (count($edits) + count($imgs) + count($links) + count($vids) > 300) { json_out(['ok'=>false,'error'=>'trop de modifications'], 400); }

const MEDIA_SRC_RE   = '#^(/|(\.\./)*)(media|wp-content|assets)/[^"\'<>\s]+\.(jpe?g|png|webp)$#i';
const VIDEO_SRC_RE   = '#^(/|(\.\./)*)(media|wp-content|assets)/[^"\'<>\s]+\.mp4$#i';

$file = resolve_page($page);
if ($file === null) { json_out(['ok'=>false,'error'=>'page inconnue'], 404); }

$original = (string)file_get_contents($file);
$doc   = load_dom($original);
$nodes = editable_nodes($doc);

$applied = [];
foreach ($edits as $id => $html) {
    if (!preg_match('/^\d+$/', (string)$id) || !isset($nodes[(int)$id])) {
        json_out(['ok'=>false,'error'=>"bloc $id introuvable — la page a peut-être changé, recharger"], 409);
    }
    if (!is_string($html) || strlen($html) > 100_000) {
        json_out(['ok'=>false,'error'=>"bloc $id invalide"], 400);
    }
    $node = $nodes[(int)$id];
    $clean = sanitize_fragment($html);
    while ($node->firstChild) { $node->removeChild($node->firstChild); }
    if ($clean !== '') {
        $frag = load_dom('<!doctype html><html><body>' . $clean . '</body></html>');
        foreach (iterator_to_array($frag->body->childNodes) as $child) {
            $node->appendChild($doc->importNode($child, true));
        }
    }
    $applied[(string)$id] = $clean;
}

// --- images : src + alt + variante mobile (picture/source) ---
$imgNodes = image_nodes($doc);
foreach ($imgs as $id => $spec) {
    if (!preg_match('/^\d+$/', (string)$id) || !isset($imgNodes[(int)$id]) || !is_array($spec)) {
        json_out(['ok'=>false,'error'=>"image $id introuvable — recharger la page"], 409);
    }
    $node = $imgNodes[(int)$id];
    $src    = (string)($spec['src'] ?? '');
    $mobile = (string)($spec['mobile'] ?? '');
    if ($src !== '') {
        if (!preg_match(MEDIA_SRC_RE, $src)) { json_out(['ok'=>false,'error'=>"source d'image non autorisée"], 400); }
        $node->setAttribute('src', $src);
        $node->removeAttribute('srcset');
    }
    if ($mobile !== '') {
        if (!preg_match(MEDIA_SRC_RE, $mobile)) { json_out(['ok'=>false,'error'=>'variante mobile non autorisée'], 400); }
        $parent = $node->parentElement;
        if ($parent === null || strtolower($parent->tagName) !== 'picture') {
            $pic = $doc->createElement('picture');
            $node->parentNode->insertBefore($pic, $node);
            $pic->appendChild($node);
            $parent = $pic;
        }
        $source = null;
        foreach ($parent->querySelectorAll('source') as $s) {
            if (str_contains((string)$s->getAttribute('media'), 'max-width')) { $source = $s; break; }
        }
        if ($source === null) {
            $source = $doc->createElement('source');
            $source->setAttribute('media', '(max-width: 640px)');
            $parent->insertBefore($source, $parent->firstChild);
        }
        $source->setAttribute('srcset', $mobile);
    }
    $alt = trim((string)($spec['alt'] ?? ''));
    if ($alt !== '') { $node->setAttribute('alt', strip_tags($alt)); }
    if ($src === '' && $mobile === '' && $alt === '') { json_out(['ok'=>false,'error'=>"image $id : rien à appliquer"], 400); }
    $applied["img:$id"] = $src ?: "mobile:$mobile";
}

// --- vidéos : src + poster + reel mobile ---
$vidNodes = video_nodes($doc);
foreach ($vids as $id => $spec) {
    if (!preg_match('/^\d+$/', (string)$id) || !isset($vidNodes[(int)$id]) || !is_array($spec)) {
        json_out(['ok'=>false,'error'=>"vidéo $id introuvable — recharger la page"], 409);
    }
    $node   = $vidNodes[(int)$id];
    $src    = (string)($spec['src'] ?? '');
    $poster = (string)($spec['poster'] ?? '');
    $mobile = (string)($spec['mobile'] ?? '');
    if ($src !== '' && !preg_match(VIDEO_SRC_RE, $src))       { json_out(['ok'=>false,'error'=>'vidéo non autorisée (MP4 local attendu)'], 400); }
    if ($mobile !== '' && !preg_match(VIDEO_SRC_RE, $mobile)) { json_out(['ok'=>false,'error'=>'reel mobile non autorisé (MP4 local attendu)'], 400); }
    if ($poster !== '' && !preg_match(MEDIA_SRC_RE, $poster)) { json_out(['ok'=>false,'error'=>'poster non autorisé'], 400); }
    if ($src === '' && $poster === '' && $mobile === '') { json_out(['ok'=>false,'error'=>"vidéo $id : rien à appliquer"], 400); }
    if ($poster !== '') { $node->setAttribute('poster', $poster); }
    if ($src !== '' || $mobile !== '') {
        $current = $src !== '' ? $src : (string)$node->getAttribute('src');
        if ($current === '') {   // src porté par un <source> existant
            foreach ($node->querySelectorAll('source') as $s) {
                if (!$s->hasAttribute('media')) { $current = (string)$s->getAttribute('src'); break; }
                $current = $current ?: (string)$s->getAttribute('src');
            }
        }
        foreach (iterator_to_array($node->querySelectorAll('source')) as $s) { $node->removeChild($s); }
        if ($mobile !== '') {
            $node->removeAttribute('src');
            $d = $doc->createElement('source'); $d->setAttribute('src', $current); $d->setAttribute('media', '(min-width: 641px)'); $d->setAttribute('type', 'video/mp4');
            $m = $doc->createElement('source'); $m->setAttribute('src', $mobile); $m->setAttribute('type', 'video/mp4');
            $node->insertBefore($m, $node->firstChild);
            $node->insertBefore($d, $m);
        } else {
            $node->setAttribute('src', $current);
        }
    }
    $applied["vid:$id"] = ($src ?: '·') . '|' . ($poster ?: '·') . '|' . ($mobile ?: '·');
}

// --- liens : href + libellé ---
$lnkNodes = link_nodes($doc);
foreach ($links as $id => $spec) {
    if (!preg_match('/^\d+$/', (string)$id) || !isset($lnkNodes[(int)$id]) || !is_array($spec)) {
        json_out(['ok'=>false,'error'=>"lien $id introuvable — recharger la page"], 409);
    }
    $href = trim((string)($spec['href'] ?? ''));
    if ($href === '' || preg_match('/^\s*(javascript|data):/i', $href)) {
        json_out(['ok'=>false,'error'=>'destination de lien non autorisée'], 400);
    }
    $node = $lnkNodes[(int)$id];
    $node->setAttribute('href', $href);
    $text = trim((string)($spec['text'] ?? ''));
    if ($text !== '' && trim($node->textContent) !== $text) { $node->textContent = $text; }
    $applied["link:$id"] = $href;
}

try {
    $backup = page_write_versioned($page, $file, $original, $doc, ['blocs'=>array_keys($applied)]);
} catch (Throwable $e) {
    json_out(['ok'=>false,'error'=>$e->getMessage()], 500);
}
json_out(['ok'=>true,'blocs'=>count($applied),'backup'=>$backup]);
