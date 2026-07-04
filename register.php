<?php
// register.php
session_start();
require_once 'config/db.php';
require_once 'includes/functions.php';

if (isLoggedIn()) redirect('/stageconnect/index.php');

$erreur  = '';
$succes  = '';
$role_default = clean($_GET['role'] ?? 'etudiant');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom   = clean($_POST['nom'] ?? '');
    $prenom= clean($_POST['prenom'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $mdp   = $_POST['mot_de_passe'] ?? '';
    $mdp2  = $_POST['mdp2'] ?? '';
    $role  = in_array($_POST['role'] ?? '', ['etudiant','entreprise']) ? $_POST['role'] : 'etudiant';

    if ($mdp !== $mdp2) {
        $erreur = "Les mots de passe ne correspondent pas.";
    } elseif (strlen($mdp) < 6) {
        $erreur = "Le mot de passe doit contenir au moins 6 caractères.";
    } else {
        $email_esc = mysqli_real_escape_string($conn, $email);
        $exists = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM utilisateurs WHERE email='$email_esc'"));
        if ($exists) {
            $erreur = "Cet email est déjà utilisé.";
        } else {
            $hash  = password_hash($mdp, PASSWORD_DEFAULT);
            $nom_e = mysqli_real_escape_string($conn, $nom);
            $pre_e = mysqli_real_escape_string($conn, $prenom);
            mysqli_query($conn,
                "INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, role)
                 VALUES ('$nom_e','$pre_e','$email_esc','$hash','$role')");
            $uid = mysqli_insert_id($conn);

            if ($role === 'etudiant') {
                mysqli_query($conn, "INSERT INTO etudiants (user_id) VALUES ($uid)");
            } else {
                $ent = mysqli_real_escape_string($conn, clean($_POST['nom_entreprise'] ?? $nom));
                mysqli_query($conn, "INSERT INTO entreprises (user_id, nom_entreprise) VALUES ($uid,'$ent')");
            }
            logActivity($conn, $uid, 'inscription', "Nouveau $role inscrit");
            $succes = "Compte créé avec succès ! <a href='login.php'>Se connecter</a>";
        }
    }
}
require_once 'includes/header.php';
?>
<div style="max-width:480px;margin:2.5rem auto;">
    <div class="card">
        <h2 style="text-align:center;margin-bottom:1.5rem;">creer un compte</h2>
        <?php if ($erreur): ?>
            <div class="alert alert-error"><?= $erreur ?></div>
        <?php endif; ?>
        <?php if ($succes): ?>
            <div class="alert alert-success"><?= $succes ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="form-group">
                <label>je suis </label>
                <select name="role" id="role-select" onchange="toggleEntreprise(this.value)">
                    <option value="etudiant"   <?= $role_default==='etudiant'  ?'selected':'' ?>>Étudiant</option>
                    <option value="entreprise" <?= $role_default==='entreprise'?'selected':'' ?>>Entreprise</option>
                </select>
            </div>
            <div class="form-group">
                <label>Nom</label>
                <input type="text" name="nom" required placeholder="Dupont">
            </div>
            <div class="form-group">
                <label>Prénom</label>
                <input type="text" name="prenom" required placeholder="Jean">
            </div>
            <div class="form-group" id="ent-field" style="display:<?= $role_default==='entreprise'?'block':'none' ?>;">
                <label>Nom de l'entreprise</label>
                <input type="text" name="nom_entreprise" placeholder="Ma Société SARL">
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" required placeholder="votre@email.com">
            </div>
            <div class="form-group">
                <label>Mot de passe</label>
                <input type="password" name="mot_de_passe" required minlength="6" placeholder="Minimum 6 caractères">
            </div>
            <div class="form-group">
                <label>Confirmer le mot de passe</label>
                <input type="password" name="mdp2" required placeholder="••••••••">
            </div>
            <button type="submit" class="btn-primary btn" style="width:100%;">Créer mon compte</button>
        </form>
        <p style="text-align:center;margin-top:1rem;font-size:0.88rem;">
            Déjà inscrit ? <a href="login.php">Se connecter</a>
            
        </p>
    </div>
</div>
<script>
function toggleEntreprise(val) {
    document.getElementById('ent-field').style.display = val === 'entreprise' ? 'block' : 'none';
}
</script>
<?php require_once 'includes/footer.php'; ?>