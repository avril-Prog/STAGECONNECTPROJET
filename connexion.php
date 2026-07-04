<?php
// Fichier : connexion.php
require_once 'db.php';
session_start();

// Si déjà connecté, rediriger directement
if (isset($_SESSION['user_role'])) {
    if ($_SESSION['user_role'] === 'etudiant')    header("Location: etudiant.php");
    elseif ($_SESSION['user_role'] === 'entreprise') header("Location: entreprise.php");
    else                                           header("Location: admin.php");
    exit;
}

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email       = trim($_POST['email'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';

    if (empty($email) || empty($mot_de_passe)) {
        $erreur = "Veuillez remplir tous les champs.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($mot_de_passe, $user['mot_de_passe'])) {
            // Connexion réussie
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_nom']  = $user['nom'];
            $_SESSION['user_role'] = $user['role'];

            // Redirection selon le rôle
            if ($user['role'] === 'etudiant')       header("Location: etudiant.php");
            elseif ($user['role'] === 'entreprise')  header("Location: entreprise.php");
            else                                     header("Location: admin.php");
            exit;
        } else {
            $erreur = "Email ou mot de passe incorrect.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion – StageConnect</title>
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
            margin-bottom: 30px;
        }
        .logo h1 {
            font-size: 28px;
            color: #1e6e4f;
            font-weight: 700;
        }
        .logo p {
            color: #6b7280;
            font-size: 14px;
            margin-top: 6px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
        }
        input {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid #d1d5db;
            border-radius: 8px;
            font-size: 15px;
            color: #111827;
            transition: border-color 0.2s;
            outline: none;
        }
        input:focus {
            border-color: #1e6e4f;
            box-shadow: 0 0 0 3px rgba(30,110,79,0.10);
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
        }
        .btn:hover { background: #155a3e; }
        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fca5a5;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .link-row {
            text-align: center;
            margin-top: 22px;
            font-size: 14px;
            color: #6b7280;
        }
        .link-row a {
            color: #1e6e4f;
            font-weight: 600;
            text-decoration: none;
        }
        .link-row a:hover { text-decoration: underline; }
        .accueil-link {
            text-align: center;
            margin-bottom: 24px;
        }
        .accueil-link a {
            font-size: 13px;
            color: #9ca3af;
            text-decoration: none;
        }
        .accueil-link a:hover { color: #1e6e4f; }
    </style>
</head>
<body>
<div class="card">
    <div class="accueil-link">
        <a href="index.php">← Retour à l'accueil</a>
    </div>

    <div class="logo">
        <h1>StageConnect</h1>
        <p>Connectez-vous à votre espace</p>
    </div>

    <?php if ($erreur): ?>
        <div class="alert-error"><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>

    <form method="POST" action="connexion.php">

        <div class="form-group">
            <label for="email">Adresse email</label>
            <input type="email" id="email" name="email"
                   placeholder="ex : amadou@email.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>

        <div class="form-group">
            <label for="mot_de_passe">Mot de passe</label>
            <input type="password" id="mot_de_passe" name="mot_de_passe"
                   placeholder="Votre mot de passe" required>
        </div>

        <button type="submit" class="btn">Se connecter</button>
    </form>

    <div class="link-row">
        Pas encore de compte ? <a href="inscription.php">S'inscrire</a>
    </div>
</div>
</body>
</html>