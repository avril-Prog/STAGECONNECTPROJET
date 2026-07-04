<?php
// Fichier : inscription.php
require_once 'db.php';
session_start();

$erreur  = '';
$succes  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom         = trim($_POST['nom'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';
    $role        = $_POST['role'] ?? '';

    // Validations
    if (empty($nom) || empty($email) || empty($mot_de_passe) || empty($role)) {
        $erreur = "Tous les champs sont obligatoires.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreur = "Adresse email invalide.";
    } elseif (strlen($mot_de_passe) < 6) {
        $erreur = "Le mot de passe doit contenir au moins 6 caractères.";
    } elseif ($mot_de_passe !== $confirmation) {
        $erreur = "Les mots de passe ne correspondent pas.";
    } elseif (!in_array($role, ['etudiant', 'entreprise', 'admin'])) {
        $erreur = "Rôle invalide.";
    } else {
        // Vérifier si l'email existe déjà
        $stmt = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $erreur = "Cet email est déjà utilisé.";
        } else {
            // Insérer le nouvel utilisateur
            $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO utilisateurs (nom, email, mot_de_passe, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$nom, $email, $hash, $role]);

            // Connexion automatique après inscription
            $id = $pdo->lastInsertId();
            $_SESSION['user_id']   = $id;
            $_SESSION['user_nom']  = $nom;
            $_SESSION['user_role'] = $role;

            // Redirection selon le rôle
            if ($role === 'etudiant')    header("Location: etudiant.php");
            elseif ($role === 'entreprise') header("Location: entreprise.php");
            else                          header("Location: admin.php");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription – StageConnect</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', sans-serif;
            /* Charge ton image de fond */
            background: url('fond connexion.jpg') no-repeat center center fixed;
            /* Force l'image à s'étirer sur toute la surface sans laisser de blanc */
            background-size: cover;
            width: 100vw;
            height: 100vh;
            
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        /* On s'assure que ton formulaire garde bien son fond blanc et son ombre */
        .card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.10);
            /* Augmentation du padding (haut/bas gauche/droite) pour l'espace interne */
            padding: 50px 46px; 
            width: 100%;
            /* Passage de 420px à 500px pour agrandir le formulaire en largeur */
            max-width: 500px; 
        }
        .logo {
            text-align: center;
            margin-bottom: 28px;
        }
        .logo h1 {
            font-size: 26px;
            color: #1e6e4f;
            font-weight: 700;
        }
        .logo p {
            color: #6b7280;
            font-size: 14px;
            margin-top: 4px;
        }
        .form-group {
            margin-bottom: 18px;
        }
        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
        }
        input, select {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid #d1d5db;
            border-radius: 8px;
            font-size: 15px;
            color: #111827;
            transition: border-color 0.2s;
            outline: none;
            background: #fff;
        }
        input:focus, select:focus {
            border-color: #1e6e4f;
            box-shadow: 0 0 0 3px rgba(30,110,79,0.10);
        }
        .role-cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }
        .role-card input[type="radio"] { display: none; }
        .role-card label {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            padding: 14px 8px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 500;
            color: #6b7280;
            transition: all 0.2s;
            text-align: center;
        }
        .role-card label .icon {
            font-size: 24px;
        }
        .role-card input[type="radio"]:checked + label {
            border-color: #1e6e4f;
            background: #f0faf5;
            color: #1e6e4f;
        }
        .btn {
            width: 100%;
            padding: 13px;
            background: #1e6e4f;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            margin-top: 8px;
        }
        .btn:hover { background: #155a3e; }
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fca5a5; }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #86efac; }
        .link-row {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
            color: #6b7280;
        }
        .link-row a { color: #1e6e4f; font-weight: 600; text-decoration: none; }
        .link-row a:hover { text-decoration: underline; }
        .divider {
            border: none;
            border-top: 1px solid #f3f4f6;
            margin: 20px 0;
        }
    </style>
</head>
<body>
<div class="card">
    <div class="logo">
        <h1>StageConnect</h1>
        <p>Créez votre compte gratuitement</p>
    </div>

    <?php if ($erreur): ?>
        <div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>

    <form method="POST" action="inscription.php">

        <div class="form-group">
            <label>Choisissez votre profil</label>
            <div class="role-cards">
                <div class="role-card">
                    <input type="radio" name="role" id="role_etudiant" value="etudiant"
                        <?= (($_POST['role'] ?? '') === 'etudiant') ? 'checked' : '' ?>>
                    <label for="role_etudiant">
                        <span class="icon">🎓</span>
                        Étudiant
                    </label>
                </div>
                <div class="role-card">
                    <input type="radio" name="role" id="role_entreprise" value="entreprise"
                        <?= (($_POST['role'] ?? '') === 'entreprise') ? 'checked' : '' ?>>
                    <label for="role_entreprise">
                        <span class="icon">🏢</span>
                        Entreprise
                    </label>
                </div>
                <div class="role-card">
                    <input type="radio" name="role" id="role_admin" value="admin"
                        <?= (($_POST['role'] ?? '') === 'admin') ? 'checked' : '' ?>>
                    <label for="role_admin">
                        <span class="icon">🛡️</span>
                        Admin
                    </label>
                </div>
            </div>
        </div>

        <hr class="divider">

        <div class="form-group">
            <label for="nom">Nom complet</label>
            <input type="text" id="nom" name="nom"
                   placeholder="ex : Amadou Diallo"
                   value="<?= htmlspecialchars($_POST['nom'] ?? '') ?>" required>
        </div>

        <div class="form-group">
            <label for="email">Adresse email</label>
            <input type="email" id="email" name="email"
                   placeholder="ex : amadou@email.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>

        <div class="form-group">
            <label for="mot_de_passe">Mot de passe</label>
            <input type="password" id="mot_de_passe" name="mot_de_passe"
                   placeholder="Au moins 6 caractères" required>
        </div>

        <div class="form-group">
            <label for="confirmation">Confirmer le mot de passe</label>
            <input type="password" id="confirmation" name="confirmation"
                   placeholder="Répétez votre mot de passe" required>
        </div>

        <button type="submit" class="btn">Créer mon compte</button>
    </form>

    <div class="link-row">
        Déjà inscrit ? <a href="connexion.php">Se connecter</a>
    </div>
</div>
</body>
</html>