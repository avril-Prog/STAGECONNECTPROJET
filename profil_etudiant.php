<?php
// etudiant/profil.php
require_once '../includes/header.php';
requireRole('etudiant');

$uid = $_SESSION['user_id'];
$user= mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM utilisateurs WHERE id=$uid"));
$etu = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM etudiants WHERE user_id=$uid"));

$succes = $erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tel     = clean($_POST['telephone'] ?? '');
    $filiere = clean($_POST['filiere']   ?? '');
    $niveau  = clean($_POST['niveau']    ?? '');
    $ville   = clean($_POST['ville']     ?? '');
    $bio     = clean($_POST['bio']       ?? '');

    $cv_path = $etu['cv_path'];
    if (!empty($_FILES['cv']['name'])) {
        $up = uploadFile($_FILES['cv'], 'cv');
        if ($up) $cv_path = $up;
        else $erreur = "Format de fichier non accepté (PDF, DOC, DOCX uniquement, max 5 Mo).";
    }

    if (!$erreur) {
        $cv_e = mysqli_real_escape_string($conn, $cv_path);
        mysqli_query($conn,
            "UPDATE etudiants SET
             telephone='$tel', filiere='$filiere', niveau='$niveau',
             ville='$ville', bio='$bio', cv_path='$cv_e'
             WHERE user_id=$uid");
        $etu = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM etudiants WHERE user_id=$uid"));
        $succes = "Profil mis à jour avec succès.";
    }
}
?>
<h2 style="margin-bottom:1.5rem;">Mon profil</h2>
<?php if ($succes): ?><div class="alert alert-success"><?= $succes ?></div><?php endif; ?>
<?php if ($erreur): ?><div class="alert alert-error"><?= $erreur ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:1.5rem;">
<div class="card">
    <h3 style="margin-bottom:1.2rem;">Informations personnelles</h3>
    <form method="POST" enctype="multipart/form-data">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
            <div class="form-group">
                <label>Nom</label>
                <input type="text" value="<?= clean($user['nom']) ?>" disabled style="background:#f1f5f9;">
            </div>
            <div class="form-group">
                <label>Prénom</label>
                <input type="text" value="<?= clean($user['prenom']) ?>" disabled style="background:#f1f5f9;">
            </div>
            <div class="form-group">
                <label>Téléphone</label>
                <input type="text" name="telephone" value="<?= clean($etu['telephone']) ?>" placeholder="+221 77 000 00 00">
            </div>
            <div class="form-group">
                <label>Ville</label>
                <input type="text" name="ville" value="<?= clean($etu['ville']) ?>" placeholder="Dakar, Thiès...">
            </div>
            <div class="form-group">
                <label>Filière</label>
                <input type="text" name="filiere" value="<?= clean($etu['filiere']) ?>" placeholder="Informatique, Gestion...">
            </div>
            <div class="form-group">
                <label>Niveau</label>
                <select name="niveau">
                    <?php foreach (['Licence 1','Licence 2','Licence 3','Master 1','Master 2','BTS','DUT','Autre'] as $n): ?>
                    <option <?= $etu['niveau']===$n?'selected':'' ?>><?= $n ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label>Biographie / Présentation</label>
            <textarea name="bio" maxlength="500" placeholder="Présentez-vous en quelques mots..."><?= clean($etu['bio']) ?></textarea>
        </div>
        <div class="form-group">
            <label>CV (PDF, DOC, DOCX — max 5 Mo)</label>
            <input type="file" name="cv" id="cv_file" accept=".pdf,.doc,.docx">
            <span id="cv_label"></span>
        </div>
        <button type="submit" class="btn-primary btn">Enregistrer le profil</button>
    </form>
</div>

<div>
    <div class="card">
        <h3>Mon CV actuel</h3>
        <?php if ($etu['cv_path']): ?>
            <p style="font-size:0.88rem;color:#16a34a;margin-bottom:0.8rem;">✅ CV enregistré</p>
            <a href="/stageconnect/<?= $etu['cv_path'] ?>" target="_blank" class="btn-primary btn">📄 Voir mon CV</a>
        <?php else: ?>
            <p style="font-size:0.88rem;color:#dc2626;">❌ Aucun CV uploadé</p>
        <?php endif; ?>
    </div>
    <div class="card" style="margin-top:1rem;">
        <h3>Complétude du profil</h3>
        <?php
        $champs  = ['telephone','filiere','niveau','ville','cv_path','bio'];
        $remplis = 0;
        foreach ($champs as $c) if (!empty($etu[$c])) $remplis++;
        $pct = round($remplis / count($champs) * 100);
        ?>
        <div style="background:#e2e8f0;border-radius:20px;height:12px;overflow:hidden;margin:0.5rem 0;">
            <div style="background:#2563eb;height:100%;width:<?= $pct ?>%;transition:width 0.5s;"></div>
        </div>
        <small style="color:#64748b;"><?= $pct ?>% complété</small>
    </div>
</div>
</div>
<?php require_once '../includes/footer.php'; ?>