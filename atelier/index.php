<?php
/** Atelier — connexion (et définition du mot de passe au premier lancement). */
require __DIR__ . '/common.php';
atelier_boot();

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw = (string)($_POST['password'] ?? '');
    if (!has_password()) {
        $pw2 = (string)($_POST['password2'] ?? '');
        if (strlen($pw) < 10)      { $err = 'Au moins 10 caractères.'; }
        elseif ($pw !== $pw2)      { $err = 'Les deux saisies diffèrent.'; }
        else {
            file_put_contents(pass_file(), password_hash($pw, PASSWORD_BCRYPT));
            chmod(pass_file(), 0600);
            $_SESSION['atelier_ok'] = true;
            header('Location: edit.php?p=/'); exit;
        }
    } else {
        if (password_verify($pw, (string)file_get_contents(pass_file()))) {
            session_regenerate_id(true);
            $_SESSION['atelier_ok'] = true;
            header('Location: edit.php?p=/'); exit;
        }
        usleep(400000);
        $err = 'Mot de passe incorrect.';
    }
}
if (is_logged_in()) { header('Location: edit.php?p=/'); exit; }
$setup = !has_password();
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Atelier · HPV</title>
<style>
:root{--green:#1e3d34;--green-dark:#142a24;--sand:#f5f0e8;--cream:#faf7f2;--gold:#8a6a33;--gold-light:#d8bd8a;--ink:#26302c}
*{box-sizing:border-box;margin:0}
body{font-family:Jost,-apple-system,'Segoe UI',sans-serif;background:var(--green);color:var(--cream);
min-height:100svh;display:grid;place-items:center;padding:24px}
.card{width:100%;max-width:380px;background:var(--green-dark);border:1px solid rgba(216,189,138,.25);
border-radius:14px;padding:36px 30px;text-align:center}
h1{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:2rem;color:var(--gold-light);letter-spacing:.04em}
.sub{font-size:.8rem;letter-spacing:.22em;text-transform:uppercase;color:var(--sand);opacity:.55;margin:6px 0 26px}
input{width:100%;padding:13px 14px;margin-bottom:12px;border-radius:8px;border:1px solid rgba(216,189,138,.35);
background:rgba(255,255,255,.06);color:var(--cream);font-size:1rem}
input:focus{outline:2px solid var(--gold-light)}
button{width:100%;padding:13px;border:0;border-radius:8px;background:var(--gold);color:var(--cream);
font-size:1rem;letter-spacing:.08em;cursor:pointer}
button:active{background:var(--gold-light);color:var(--green-dark)}
.err{color:#e8a9a0;font-size:.85rem;margin-bottom:12px}
.note{font-size:.78rem;opacity:.6;margin-top:18px;line-height:1.5}
</style></head><body>
<form class="card" method="post" autocomplete="off">
  <h1>Hôtel de la Poste</h1>
  <div class="sub">Atelier · édition du site</div>
  <?php if ($err): ?><div class="err"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  <?php if ($setup): ?>
    <input type="password" name="password"  placeholder="Choisir le mot de passe" required>
    <input type="password" name="password2" placeholder="Le confirmer" required>
    <button>Créer l'accès</button>
    <div class="note">Premier lancement : ce mot de passe protégera l'Atelier.<br>Il est stocké chiffré, hors du code.</div>
  <?php else: ?>
    <input type="password" name="password" placeholder="Mot de passe" required autofocus>
    <button>Entrer</button>
  <?php endif; ?>
</form>
</body></html>
