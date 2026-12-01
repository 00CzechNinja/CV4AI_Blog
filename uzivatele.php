<?php
session_start();

// Stranka je dostupna pouze prihlasenym uzivatelum.
if (!isset($_SESSION["username"])) {
    header("Location: login.php");
    exit;
}

$host = "192.168.100.88";
$dbname = "s2023MichalTesak_blog1";
$username = "s2023MichalTesak";
$password = "Student123";

// CSRF token chrani formulare pred odeslanim z cizi stranky.
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$flash = $_SESSION["uzivatele_flash"] ?? null;
unset($_SESSION["uzivatele_flash"]);

$pdo = null;
$uzivatele = [];
$nacteno = false;

try {
    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token = $_POST["csrf_token"] ?? "";
        if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
            $_SESSION["uzivatele_flash"] = [
                "typ" => "danger",
                "text" => "Neplatný požadavek. Obnovte stránku a zkuste to znovu.",
            ];
            header("Location: uzivatele.php");
            exit;
        }

        $akce = $_POST["action"] ?? "";
        $id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);

        if ($id === false || $id === null || $id < 1) {
            $_SESSION["uzivatele_flash"] = [
                "typ" => "danger",
                "text" => "Neplatné ID uživatele.",
            ];
            header("Location: uzivatele.php");
            exit;
        }

        if ($akce === "update") {
            $nicknameRaw = $_POST["username"] ?? "";
            $nickname = is_string($nicknameRaw) ? trim($nicknameRaw) : "";

            if ($nickname === "") {
                $_SESSION["uzivatele_flash"] = [
                    "typ" => "danger",
                    "text" => "Nickname nesmí být prázdný.",
                ];
            } else {
                // Ověříme, že nickname nepoužívá jiný uživatel.
                $kontrola = $pdo->prepare(
                    "SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1"
                );
                $kontrola->execute([
                    ":username" => $nickname,
                    ":id" => $id,
                ]);

                if ($kontrola->fetch()) {
                    $_SESSION["uzivatele_flash"] = [
                        "typ" => "danger",
                        "text" => "Tento nickname už používá jiný uživatel.",
                    ];
                } else {
                    $puvodni = $pdo->prepare("SELECT username FROM users WHERE id = :id");
                    $puvodni->execute([":id" => $id]);
                    $puvodniNickname = $puvodni->fetchColumn();

                    if ($puvodniNickname === false) {
                        $_SESSION["uzivatele_flash"] = [
                            "typ" => "danger",
                            "text" => "Uživatel nebyl nalezen.",
                        ];
                    } else {
                        $update = $pdo->prepare(
                            "UPDATE users SET username = :username WHERE id = :id"
                        );
                        $update->execute([
                            ":username" => $nickname,
                            ":id" => $id,
                        ]);

                        // Pokud měníme vlastní nickname, aktualizujeme také session.
                        if ($_SESSION["username"] === $puvodniNickname) {
                            $_SESSION["username"] = $nickname;
                        }

                        $_SESSION["uzivatele_flash"] = [
                            "typ" => "success",
                            "text" => "Nickname byl úspěšně změněn.",
                        ];
                    }
                }
            }
        } elseif ($akce === "delete") {
            $mazany = $pdo->prepare("SELECT username FROM users WHERE id = :id");
            $mazany->execute([":id" => $id]);
            $mazanyNickname = $mazany->fetchColumn();

            if ($mazanyNickname === false) {
                $_SESSION["uzivatele_flash"] = [
                    "typ" => "danger",
                    "text" => "Uživatel nebyl nalezen.",
                ];
            } else {
                $delete = $pdo->prepare("DELETE FROM users WHERE id = :id");
                $delete->execute([":id" => $id]);

                // Pokud byl smazán právě přihlášený účet, ukončíme jeho session.
                if ($_SESSION["username"] === $mazanyNickname) {
                    session_unset();
                    session_destroy();
                    header("Location: login.php");
                    exit;
                }

                $_SESSION["uzivatele_flash"] = [
                    "typ" => "success",
                    "text" => "Uživatel byl úspěšně smazán.",
                ];
            }
        } else {
            $_SESSION["uzivatele_flash"] = [
                "typ" => "danger",
                "text" => "Neznámá akce.",
            ];
        }

        header("Location: uzivatele.php");
        exit;
    }

    // Načteme pouze ID a nickname. Heslo se nikdy neposílá do HTML.
    $statement = $pdo->query("SELECT id, username FROM users ORDER BY id ASC");
    $uzivatele = $statement->fetchAll();
    $nacteno = true;
} catch (PDOException $e) {
    $flash = [
        "typ" => "danger",
        "text" => "Došlo k chybě při práci s databází.",
    ];
    $nacteno = false;
}

require_once("layout/header.php");
require_once("layout/navigation.php");
?>

<div class="container mt-3">
    <h1 class="mb-3">Uživatelé</h1>

    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash["typ"], ENT_QUOTES, "UTF-8") ?>" role="alert">
            <?= htmlspecialchars($flash["text"], ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <?php if (!$nacteno): ?>
        <div class="alert alert-danger" role="alert">Uživatele se nepodařilo načíst.</div>
    <?php else: ?>
        <div class="border rounded-3 overflow-auto">
            <table class="table table-striped align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Nickname (username)</th>
                    <th scope="col">Akce</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($uzivatele as $uzivatel): ?>
                    <?php
                    $idUzivatele = (int) $uzivatel["id"];
                    $updateFormId = "update-form-" . $idUzivatele;
                    $deleteFormId = "delete-form-" . $idUzivatele;
                    ?>
                    <tr>
                        <td><?= $idUzivatele ?></td>
                        <td>
                            <input
                                form="<?= htmlspecialchars($updateFormId, ENT_QUOTES, "UTF-8") ?>"
                                type="text"
                                class="form-control"
                                name="username"
                                value="<?= htmlspecialchars($uzivatel["username"], ENT_QUOTES, "UTF-8") ?>"
                                aria-label="Nickname uživatele <?= $idUzivatele ?>"
                                required
                            >
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <form id="<?= htmlspecialchars($updateFormId, ENT_QUOTES, "UTF-8") ?>" method="POST" action="uzivatele.php">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="id" value="<?= $idUzivatele ?>">
                                </form>
                                <button type="submit" form="<?= htmlspecialchars($updateFormId, ENT_QUOTES, "UTF-8") ?>" class="btn btn-primary">
                                    Uložit
                                </button>

                                <form id="<?= htmlspecialchars($deleteFormId, ENT_QUOTES, "UTF-8") ?>" method="POST" action="uzivatele.php" onsubmit="return confirm('Opravdu smazat?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $idUzivatele ?>">
                                    <button type="submit" class="btn btn-danger">Smazat</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (count($uzivatele) === 0): ?>
                    <tr>
                        <td colspan="3" class="text-center">V databázi zatím nejsou žádní uživatelé.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
require_once("layout/footer.php");
?>
