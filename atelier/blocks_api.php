<?php
/**
 * Atelier — opérations de structure (mode Blocs).
 * Une opération par requête, appliquée immédiatement avec versionnement :
 * up / down / dup / del / insert (depuis la bibliothèque) / savelib / undo.
 */
require __DIR__ . '/common.php';
atelier_boot();
if (!is_logged_in()) { json_out(['ok'=>false,'error'=>'session expirée'], 401); }

if (($_GET['a'] ?? '') === 'history') {
    $page = (string)($_GET['p'] ?? '');
    if (resolve_page($page) === null) { json_out(['ok'=>false,'error'=>'page inconnue'], 404); }
    $slug = trim($page, '/') === '' ? '_home' : str_replace('/', '__', trim($page, '/'));
    $hdir = DATA_DIR . "/history/$slug";
    // journal → libellé par fichier de backup
    $labels = [];
    if (is_file(DATA_DIR . '/journal.jsonl')) {
        foreach (array_slice(file(DATA_DIR . '/journal.jsonl'), -500) as $line) {
            $e = json_decode($line, true);
            if (($e['page'] ?? '') === $page && !empty($e['backup'])) {
                $labels[basename($e['backup'])] = op_label($e['op'] ?? null);
            }
        }
    }
    $out = [];
    foreach (glob("$hdir/*.html") ?: [] as $f) {
        $name = basename($f);
        if ($name === 'origin.html') { continue; }
        $out[] = ['file'=>$name, 'mtime'=>filemtime($f),
                  'label'=>$labels[$name] ?? (str_contains($name,'-redo') ? 'Annulation' : 'Modification'),
                  'date'=>date('d.m.Y H:i:s', filemtime($f))];
    }
    usort($out, fn($a,$b) => $b['mtime'] <=> $a['mtime']);
    $origin = is_file("$hdir/origin.html")
        ? ['file'=>'origin.html','label'=>'Page d\'origine (avant toute modification)','date'=>date('d.m.Y H:i', filemtime("$hdir/origin.html"))]
        : null;
    $trash = [];
    foreach (glob(DATA_DIR . "/trash/$slug/*.html") ?: [] as $f) {
        $trash[] = ['file'=>basename($f), 'mtime'=>filemtime($f),
                    'label'=>$labels[basename($f)] ?? 'Version écartée',
                    'date'=>date('d.m.Y H:i:s', filemtime($f))];
    }
    usort($trash, fn($a,$b) => $b['mtime'] <=> $a['mtime']);
    json_out(['ok'=>true,'origin'=>$origin,'versions'=>$out,'trash'=>$trash]);
}

if (($_GET['a'] ?? '') === 'lib') {
    json_out(['ok'=>true,'blocks'=>array_map(
        fn($b) => ['id'=>$b['id'],'label'=>$b['label'],'tag'=>$b['tag'],'excerpt'=>$b['excerpt'],'ts'=>$b['ts']],
        blocks_list())]);
}

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in) || !check_csrf($in['csrf'] ?? null)) { json_out(['ok'=>false,'error'=>'jeton expiré — recharger la page'], 403); }

$page = (string)($in['page'] ?? '');
$op   = (string)($in['op'] ?? '');
$file = resolve_page($page);
if ($file === null) { json_out(['ok'=>false,'error'=>'page inconnue'], 404); }

$original = (string)file_get_contents($file);
$doc  = load_dom($original);
$secs = section_nodes($doc);

$secId = $in['sec'] ?? null;
$node  = null;
if ($secId !== null) {
    if (!preg_match('/^\d+$/', (string)$secId) || !isset($secs[(int)$secId])) {
        json_out(['ok'=>false,'error'=>'bloc introuvable — recharger la page'], 409);
    }
    $node = $secs[(int)$secId];
}

switch ($op) {
    case 'up':
    case 'down':
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc requis'], 400); }
        $idx = (int)$secId;
        $swap = $secs[$idx + ($op === 'up' ? -1 : 1)] ?? null;
        if (!$swap) { json_out(['ok'=>false,'error'=>'déjà en bout de page'], 400); }
        // insertion relative au VOISIN (son parent peut différer : frontière de <main>)
        if ($op === 'up') { $swap->parentNode->insertBefore($node, $swap); }
        else { $swap->parentNode->insertBefore($node, $swap->nextSibling); }
        break;

    case 'dup':
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc requis'], 400); }
        $copy = $node->cloneNode(true);
        // ne pas dupliquer un id : unicité HTML
        if ($copy instanceof \Dom\Element && $copy->hasAttribute('id')) { $copy->removeAttribute('id'); }
        $node->parentNode->insertBefore($copy, $node->nextSibling);
        break;

    case 'del':
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc requis'], 400); }
        if (count($secs) <= 1) { json_out(['ok'=>false,'error'=>'impossible de supprimer le dernier bloc'], 400); }
        $node->parentNode->removeChild($node);
        break;

    case 'iup': case 'idown': case 'idup': case 'idel': {
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc requis'], 400); }
        $itemId = $in['item'] ?? null;
        $items = item_nodes($node);
        if (!preg_match('/^\d+$/', (string)$itemId) || !isset($items[(int)$itemId])) {
            json_out(['ok'=>false,'error'=>'élément introuvable — recharger la page'], 409);
        }
        $it = $items[(int)$itemId];
        if ($op === 'iup' || $op === 'idown') {
            $sw = sibling_same($it, $op === 'iup' ? 'prev' : 'next');
            if (!$sw) { json_out(['ok'=>false,'error'=>'déjà au bout de son groupe'], 400); }
            if ($op === 'iup') { $sw->parentNode->insertBefore($it, $sw); }
            else { $sw->parentNode->insertBefore($it, $sw->nextSibling); }
        } elseif ($op === 'idup') {
            $copy = $it->cloneNode(true);
            if ($copy instanceof \Dom\Element && $copy->hasAttribute('id')) { $copy->removeAttribute('id'); }
            $it->parentNode->insertBefore($copy, $it->nextSibling);
        } else {
            $it->parentNode->removeChild($it);
        }
        break;
    }

    case 'savelib': {
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc requis'], 400); }
        $label = trim((string)($in['label'] ?? '')) ?: ('Bloc ' . date('d.m H:i'));
        $html  = $doc->saveHtml($node);
        $text  = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
        $id = bin2hex(random_bytes(6));
        file_put_contents(blocks_dir() . "/$id.json", json_encode([
            'id'=>$id, 'label'=>mb_substr($label, 0, 60), 'tag'=>strtolower($node->tagName),
            'excerpt'=>mb_substr($text, 0, 140), 'ts'=>date('c'), 'from'=>$page, 'html'=>$html,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        json_out(['ok'=>true,'saved'=>$id]);   // aucune modification de page
    }

    case 'insert': {
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc de référence requis'], 400); }
        $libId = (string)($in['lib'] ?? '');
        if (!preg_match('/^[a-f0-9]{12}$/', $libId) || !is_file(blocks_dir() . "/$libId.json")) {
            json_out(['ok'=>false,'error'=>'bloc de bibliothèque inconnu'], 404);
        }
        $b = json_decode((string)file_get_contents(blocks_dir() . "/$libId.json"), true);
        $frag = load_dom('<!doctype html><html><body>' . $b['html'] . '</body></html>');
        foreach (iterator_to_array($frag->body->childNodes) as $child) {
            $imported = $doc->importNode($child, true);
            if ($imported instanceof \Dom\Element && $imported->hasAttribute('id')) { $imported->removeAttribute('id'); }
            $node->parentNode->insertBefore($imported, $node->nextSibling);
        }
        break;
    }

    case 'vtrash': case 'vrestore': case 'vempty': {
        $slug = trim($page, '/') === '' ? '_home' : str_replace('/', '__', trim($page, '/'));
        $hdir = DATA_DIR . "/history/$slug"; $tdir = DATA_DIR . "/trash/$slug";
        if ($op === 'vempty') {
            $n = 0;
            foreach (glob("$tdir/*.html") ?: [] as $f) { @unlink($f); $n++; }
            json_out(['ok'=>true,'emptied'=>$n]);
        }
        $vfile = (string)($in['file'] ?? '');
        if (!preg_match('/^[A-Za-z0-9._-]+\.html$/', $vfile) || $vfile === 'origin.html') {
            json_out(['ok'=>false,'error'=>'version invalide'], 400);
        }
        if ($op === 'vtrash') {
            if (!is_file("$hdir/$vfile")) { json_out(['ok'=>false,'error'=>'version introuvable'], 404); }
            if (!is_dir($tdir)) { mkdir($tdir, 0755, true); }
            rename("$hdir/$vfile", "$tdir/$vfile");
            json_out(['ok'=>true]);
        }
        if (!is_file("$tdir/$vfile")) { json_out(['ok'=>false,'error'=>'version introuvable dans la corbeille'], 404); }
        if (!is_dir($hdir)) { mkdir($hdir, 0755, true); }
        rename("$tdir/$vfile", "$hdir/$vfile");
        json_out(['ok'=>true]);
    }

    case 'restore': {
        $vfile = (string)($in['file'] ?? '');
        if (!preg_match('/^[A-Za-z0-9._-]+\.html$/', $vfile)) { json_out(['ok'=>false,'error'=>'version invalide'], 400); }
        $slug = trim($page, '/') === '' ? '_home' : str_replace('/', '__', trim($page, '/'));
        $vpath = DATA_DIR . "/history/$slug/$vfile";
        if (!is_file($vpath)) { json_out(['ok'=>false,'error'=>'version introuvable'], 404); }
        $doc = load_dom((string)file_get_contents($vpath));   // la version choisie devient la page
        break;
    }

    case 'propagate': {
        if (!$node) { json_out(['ok'=>false,'error'=>'bloc requis'], 400); }
        if (!is_shared_block($node)) {
            json_out(['ok'=>false,'error'=>'seuls les blocs partagés (footer, menu, bandeau) sont propagables'], 403);
        }
        set_time_limit(300);
        $LANGS = ['fr','es','de','it','nl','ru','id'];
        $seg = explode('/', trim($page, '/'))[0] ?? '';
        $lang = in_array($seg, $LANGS, true) ? $seg : '';
        $tag = strtolower($node->tagName);
        $id  = (string)$node->getAttribute('id');
        $cls = explode(' ', trim((string)$node->getAttribute('class')))[0] ?? '';
        $applied = 0; $skipped = 0;
        $rii = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(DOCROOT, FilesystemIterator::SKIP_DOTS),
            fn($c) => !in_array($c->getFilename(), ['atelier','data','media','wp-content','assets','.git','.github','_deploy'], true)));
        foreach ($rii as $f) {
            if ($f->getFilename() !== 'index.html') { continue; }
            $rel = substr(dirname($f->getPathname()), strlen(DOCROOT));
            $tpage = ($rel === '' ? '/' : $rel . '/');
            $tseg = explode('/', trim($tpage, '/'))[0] ?? '';
            $tlang = in_array($tseg, $LANGS, true) ? $tseg : '';
            if ($tlang !== $lang || $tpage === $page) { continue; }
            $torig = (string)file_get_contents($f->getPathname());
            $tdoc  = load_dom($torig);
            $target = null;
            foreach (section_nodes($tdoc) as $cand) {
                if (strtolower($cand->tagName) !== $tag) { continue; }
                if (in_array($tag, ['footer','nav'], true)) { $target = $cand; break; }  // uniques par page
                if ($id !== '' && (string)$cand->getAttribute('id') === $id) { $target = $cand; break; }
                if ($id === '' && $cls !== '' && (explode(' ', trim((string)$cand->getAttribute('class')))[0] ?? '') === $cls) { $target = $cand; break; }
            }
            if ($target === null) { $skipped++; continue; }
            $fresh = $tdoc->importNode($node->cloneNode(true), true);
            $target->parentNode->replaceChild($fresh, $target);
            try {
                page_write_versioned($tpage, $f->getPathname(), $torig, $tdoc, ['op'=>'propagate','from'=>$page]);
                $applied++;
            } catch (Throwable $e) { $skipped++; }
        }
        json_out(['ok'=>true,'op'=>'propagate','applied'=>$applied,'skipped'=>$skipped,
                  'lang'=>$lang === '' ? 'EN' : strtoupper($lang)]);
    }

    case 'undo': {
        $slug = trim($page, '/') === '' ? '_home' : str_replace('/', '__', trim($page, '/'));
        $hist = glob(DATA_DIR . "/history/$slug/*.html"); sort($hist);
        $last = end($hist);
        if (!$last) { json_out(['ok'=>false,'error'=>'aucune version précédente'], 404); }
        $prev = (string)file_get_contents($last);
        // la version actuelle part à l'historique, la précédente revient — et on retire
        // l'entrée consommée pour que « Annuler » remonte bien le fil.
        $stamp = date('Ymd-His') . '-' . substr((string)hrtime(true), -6) . '-redo';
        file_put_contents(DATA_DIR . "/history/$slug/$stamp.html", $original);
        unlink($last);
        $tmp = $file . '.atelier-tmp';
        if (file_put_contents($tmp, $prev) === false || !rename($tmp, $file)) {
            @unlink($tmp); json_out(['ok'=>false,'error'=>'écriture impossible'], 500);
        }
        json_out(['ok'=>true,'undone'=>basename($last)]);
    }

    default:
        json_out(['ok'=>false,'error'=>'opération inconnue'], 400);
}

try {
    $backup = page_write_versioned($page, $file, $original, $doc, ['op'=>$op,'sec'=>$secId]);
} catch (Throwable $e) {
    json_out(['ok'=>false,'error'=>$e->getMessage()], 500);
}
json_out(['ok'=>true,'op'=>$op,'backup'=>$backup]);
