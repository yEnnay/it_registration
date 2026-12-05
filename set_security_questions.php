<?php
// Final registration step: save user and their security questions
require_once 'php/config.php';

// Ensure we have pending registration data from register.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['pending_registration'])) {
    // If no data, send back to registration form
    header('Location: register.php');
    exit();
}

$pending = $_SESSION['pending_registration'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_questions'])) {
    try {
        $pdo->beginTransaction();

        // Insert user into users table
        $stmtUser = $pdo->prepare("INSERT INTO users (
                id_number,
                first_name,
                middle_name,
                last_name,
                name_extension,
                birthdate,
                age,
                username,
                password,
                purok_street,
                barangay,
                municipality_city,
                province,
                country,
                zip_code
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $stmtUser->execute([
            $pending['user_id'],
            $pending['first_name'],
            $pending['middle_name'],
            $pending['last_name'],
            $pending['extension_name'],
            $pending['date_of_birth'],
            $pending['age'],
            $pending['username'],
            $pending['password_hash'],
            $pending['street'],
            $pending['barangay'],
            $pending['city'],
            $pending['province'],
            $pending['country'],
            $pending['zip_code']
        ]);

        $userId = (int)$pdo->lastInsertId();

        // Insert up to 3 security questions
        $stmtQ = $pdo->prepare("INSERT INTO auth_questions (user_id, question, answer) VALUES (?, ?, ?)");

        for ($i = 1; $i <= 3; $i++) {
            $q = trim($_POST['question' . $i] ?? '');
            $a = trim($_POST['answer' . $i] ?? '');
            if ($q !== '' && $a !== '') {
                $stmtQ->execute([$userId, $q, $a]);
            }
        }

        $pdo->commit();

        // Clear pending registration and redirect to login
        unset($_SESSION['pending_registration']);
        header('Location: login.php?registered=1');
        exit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errorMessage = 'Failed to complete registration. Please try again.';
    }
}

require_once 'php/header.php';
?>

<style>
    /* Compact layout so questions fit without much scrolling */
    .sq-page-wrapper {
        min-height: calc(100vh - 140px); /* header + footer space */
        padding: 80px 16px 40px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        box-sizing: border-box;
    }

    .sq-page-wrapper .hero {
        margin-bottom: 10px;
        text-align: center;
    }

    .sq-page-wrapper .hero-title {
        margin-bottom: 4px;
    }

    .sq-page-wrapper .home-page {
        margin: 0;
        width: 100%;
        max-width: 760px;
    }

    @media (max-height: 600px) {
        .sq-page-wrapper {
            padding-top: 70px;
            justify-content: flex-start;
        }
    }
</style>

<div class="sq-page-wrapper">

<section class="hero">
    <h2 class="hero-title">Set Your Security Questions</h2>
    <p class="hero-subtitle">Add security questions to help protect your account.</p>
</section>

<section class="home-page">
    <?php if (!empty($errorMessage)): ?>
        <p style="color: red; margin-bottom: 10px;">
            <?php echo htmlspecialchars($errorMessage); ?>
        </p>
    <?php endif; ?>

    <form method="POST" style="max-width: 700px; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.08);">
        <h3 style="margin-bottom: 15px; color: rgb(111, 78, 55);">Security Questions</h3>

        <?php
            // Predefined choices per slot (different options per question number)
            $questionChoices = [
                1 => [
                    "What is your mother's maiden name?",
                    "What was the name of your first pet?",
                    "What city were you born in?"
                ],
                2 => [
                    "What is the name of your favorite teacher?",
                    "What is your favorite book?",
                    "What is the name of your elementary school?"
                ],
                3 => [
                    "What is your dream job?",
                    "What is your favorite movie?",
                    "What is the name of your best friend?"
                ],
            ];
        ?>

        <?php for ($i = 1; $i <= 3; $i++): ?>
            <div style="margin-bottom: 14px;">
                <label for="question<?php echo $i; ?>" style="display:block; font-size: 0.9rem; margin-bottom: 4px;">Question <?php echo $i; ?></label>
                <select
                    id="question<?php echo $i; ?>"
                    name="question<?php echo $i; ?>"
                    style="width:100%; padding:6px 8px; border-radius:4px; border:1px solid #bbb; font-size:0.9rem; margin-bottom:5px;"
                    <?php echo $i === 1 ? 'required' : ''; ?>
                >
                    <option value="">-- Select a question --</option>
                    <?php foreach ($questionChoices[$i] as $choice): ?>
                        <option value="<?php echo htmlspecialchars($choice); ?>"><?php echo htmlspecialchars($choice); ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="answer<?php echo $i; ?>" style="display:block; font-size: 0.9rem; margin-bottom: 4px;">Answer <?php echo $i; ?></label>
                <input
                    type="text"
                    id="answer<?php echo $i; ?>"
                    name="answer<?php echo $i; ?>"
                    style="width:100%; padding:6px 8px; border-radius:4px; border:1px solid #bbb; font-size:0.9rem;"
                    placeholder="Enter the answer"
                    <?php echo $i === 1 ? 'required' : ''; ?>
                >
            </div>
        <?php endfor; ?>

        <div style="text-align:center; margin-top: 10px;">
            <button
                type="submit"
                name="save_questions"
                style="background: rgb(111, 78, 55); color:#fff; border:none; padding:8px 32px; border-radius:999px; cursor:pointer; font-weight:600; font-size:0.95rem;"
            >
                Finish Registration
            </button>
        </div>
    </form>
</section>

</div>

<?php require_once 'php/footer.php'; ?>
