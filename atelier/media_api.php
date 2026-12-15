<?php
/** Atelier — API de la bibliothèque de médias (JSON). */
require __DIR__ . '/common.php';
atelier_boot();
if (!is_logged_in()) { json_out(['ok'=>false,'error'=>'session expirée'], 401); }

$action = $_GET['a'] ?? $_POST['a'] ?? '';

if ($action === 'list') {
    json_out(['ok'=>true,'media'=>array_reverse(media_index()),'base'=>MEDIA_URL]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !check_csrf($_POST['csrf'] ?? ($_GET['csrf'] ?? null))) {
    json_out(['ok'=>false,'error'=>'jeton expiré — recharger la page'], 403);
}

switch ($action) {
    case 'upload':
        $done = []; $errs = [];
        $files = $_FILES['files'] ?? null;
        if (!$files) { json_out(['ok'=>false,'error'=>'aucun fichier'], 400); }
        foreach ((array)$files['name'] as $i => $name) {
            if (($files['error'][$i] ?? 1) !== UPLOAD_ERR_OK) { $errs[] = "$name : erreur de transfert"; continue; }
            try { $done[] = media_import($files['tmp_name'][$i], (string)$name); }
            catch (Throwable $e) { $errs[] = "$name : " . $e->getMessage(); }
        }
        json_out(['ok'=>true,'added'=>$done,'errors'=>$errs]);

    case 'alt':
        $id = (string)($_POST['id'] ?? ''); $alt = trim((string)($_POST['alt'] ?? ''));
        $idx = media_index();
        foreach ($idx as &$m) { if ($m['id'] === $id) { $m['alt'] = $alt; media_index_save($idx); json_out(['ok'=>true]); } }
        json_out(['ok'=>false,'error'=>'média inconnu'], 404);

    case 'scan':
        $id = (string)($_POST['id'] ?? '');
        $idx = media_index();
        foreach ($idx as &$m) {
            if ($m['id'] === $id) {
                $m['usages'] = media_scan_usage($m); media_index_save($idx);
                json_out(['ok'=>true,'usages'=>$m['usages']]);
            }
        }
        json_out(['ok'=>false,'error'=>'média inconnu'], 404);

    case 'delete':
        $id = (string)($_POST['id'] ?? '');
        $idx = media_index();
        foreach ($idx as $k => $m) {
            if ($m['id'] === $id) {
                $usages = media_scan_usage($m);           // toujours re-vérifié au moment T
                if ($usages) { json_out(['ok'=>false,'error'=>'utilisée sur : '.implode(', ', array_slice($usages,0,5)).(count($usages)>5?'…':'')], 409); }
                @unlink(MEDIA_DIR . '/' . $m['path']);
                foreach ($m['variants'] as $v) { @unlink(MEDIA_DIR . '/' . $v); }
                unset($idx[$k]); media_index_save(array_values($idx));
                json_out(['ok'=>true]);
            }
        }
        json_out(['ok'=>false,'error'=>'média inconnu'], 404);
}
json_out(['ok'=>false,'error'=>'action inconnue'], 400);
