<?php
require_once '../../config/config.php';

requireRole('manager');

// ------------------------------------------------------------
// Settings
// ------------------------------------------------------------
$uploadDir = __DIR__ . '/../../uploads/goats/';     // filesystem path
$uploadUrl = BASE_URL . '/uploads/goats/';          // public URL
$maxPhotoSize = 2 * 1024 * 1024;                    // 2 MB

$section = $_GET['section'] ?? 'goats';
if (!in_array($section, ['goats', 'breeding'], true)) {
    $section = 'goats';
}
$action = $_GET['action'] ?? '';

// ------------------------------------------------------------
// Helpers
// ------------------------------------------------------------

// Validates and stores an uploaded goat photo.
// Returns [filename|null, error|null]. [null, null] = nothing uploaded.
function saveGoatPhoto(array $file, string $uploadDir, int $maxSize): array {
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($err === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return [null, 'Photo is too large (max 2 MB).'];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return [null, 'Photo upload failed. Please try again.'];
    }
    if ($file['size'] > $maxSize) {
        return [null, 'Photo is too large (max 2 MB).'];
    }

    // Check the real file type, not the name the browser sent
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return [null, 'Photo must be a JPG, PNG or WEBP image.'];
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return [null, 'Could not create the upload folder.'];
    }

    // Random server-side filename (never trust the original name)
    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        return [null, 'Could not save the uploaded photo.'];
    }

    return [$filename, null];
}

function deleteGoatPhoto(?string $filename, string $uploadDir): void {
    if ($filename && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename)) {
        $path = $uploadDir . $filename;
        if (is_file($path)) {
            unlink($path);
        }
    }
}

function flashAndRedirect(string $message, string $url): void {
    $_SESSION['alert'] = $message;
    header('Location: ' . $url);
    exit;
}

function validDate(string $date): bool {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date && $d <= new DateTime('today');
}

$userId    = $_SESSION['user_id'];
$userEmail = $_SESSION['user_email'];

// ------------------------------------------------------------
// GOATS
// ------------------------------------------------------------
if ($section === 'goats') {

    // Create goat
    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $tag   = trim($_POST['goat_tag_number'] ?? '');
        $breed = trim($_POST['goat_breed'] ?? '');
        $sex   = $_POST['goat_sex'] ?? '';
        $birth = trim($_POST['goat_birth_date'] ?? '');

        if ($tag === '' || $breed === '' || !in_array($sex, ['Male', 'Female'], true)
            || !validDate($birth) || strlen($tag) > 20 || strlen($breed) > 50) {
            flashAndRedirect('Please fill in all fields correctly.', 'index.php?section=goats&action=create');
        }

        [$photo, $photoError] = saveGoatPhoto($_FILES['goat_photo'] ?? [], $uploadDir, $maxPhotoSize);
        if ($photoError) {
            flashAndRedirect($photoError, 'index.php?section=goats&action=create');
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO goats (
                    goat_tag_number, goat_breed, goat_sex, goat_birth_date, goat_photo
                ) VALUES (?,?,?,?,?)
            ");
            $stmt->execute([$tag, $breed, $sex, $birth, $photo]);

            logActivity($pdo, $userId, $userEmail, 'create_goat', 'success');
            if ($photo) {
                logActivity($pdo, $userId, $userEmail, 'upload_goat_photo', 'success');
            }
            flashAndRedirect('Goat saved successfully.', 'index.php?section=goats');
        } catch (PDOException $e) {
            deleteGoatPhoto($photo, $uploadDir);
            logActivity($pdo, $userId, $userEmail, 'create_goat', 'failed');
            $msg = ($e->getCode() === '23000')
                ? 'That tag number already exists.'
                : 'Could not save the goat.';
            flashAndRedirect($msg, 'index.php?section=goats&action=create');
        }
    }

    // Update goat
    if ($action === 'update') {
        $goatId = (int)($_GET['id'] ?? 0);

        $stmt = $pdo->prepare("SELECT * FROM goats WHERE goat_id = ?");
        $stmt->execute([$goatId]);
        $goat = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$goat) {
            flashAndRedirect('Goat not found.', 'index.php?section=goats');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $tag   = trim($_POST['goat_tag_number'] ?? '');
            $breed = trim($_POST['goat_breed'] ?? '');
            $sex   = $_POST['goat_sex'] ?? '';
            $birth = trim($_POST['goat_birth_date'] ?? '');
            $back  = 'index.php?section=goats&action=update&id=' . $goatId;

            if ($tag === '' || $breed === '' || !in_array($sex, ['Male', 'Female'], true)
                || !validDate($birth) || strlen($tag) > 20 || strlen($breed) > 50) {
                flashAndRedirect('Please fill in all fields correctly.', $back);
            }

            [$newPhoto, $photoError] = saveGoatPhoto($_FILES['goat_photo'] ?? [], $uploadDir, $maxPhotoSize);
            if ($photoError) {
                flashAndRedirect($photoError, $back);
            }

            // Decide what the photo column becomes
            $photo = $goat['goat_photo'];
            if ($newPhoto) {
                $photo = $newPhoto;
            } elseif (isset($_POST['remove_photo'])) {
                $photo = null;
            }

            try {
                $stmt = $pdo->prepare("
                    UPDATE goats
                    SET goat_tag_number = ?, goat_breed = ?, goat_sex = ?,
                        goat_birth_date = ?, goat_photo = ?
                    WHERE goat_id = ?
                ");
                $stmt->execute([$tag, $breed, $sex, $birth, $photo, $goatId]);

                // Remove the old file only after the DB update succeeded
                if ($photo !== $goat['goat_photo']) {
                    deleteGoatPhoto($goat['goat_photo'], $uploadDir);
                    if ($newPhoto) {
                        logActivity($pdo, $userId, $userEmail, 'upload_goat_photo', 'success');
                    }
                }
                logActivity($pdo, $userId, $userEmail, 'update_goat', 'success');
                flashAndRedirect('Goat updated successfully.', 'index.php?section=goats');
            } catch (PDOException $e) {
                deleteGoatPhoto($newPhoto, $uploadDir);
                logActivity($pdo, $userId, $userEmail, 'update_goat', 'failed');
                $msg = ($e->getCode() === '23000')
                    ? 'That tag number already exists.'
                    : 'Could not update the goat.';
                flashAndRedirect($msg, $back);
            }
        }
    }

    // Delete goat (POST only)
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $goatId = (int)($_POST['goat_id'] ?? 0);

        $stmt = $pdo->prepare("SELECT goat_photo FROM goats WHERE goat_id = ?");
        $stmt->execute([$goatId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            flashAndRedirect('Goat not found.', 'index.php?section=goats');
        }

        try {
            $stmt = $pdo->prepare("DELETE FROM goats WHERE goat_id = ?");
            $stmt->execute([$goatId]);
            deleteGoatPhoto($row['goat_photo'], $uploadDir);
            logActivity($pdo, $userId, $userEmail, 'delete_goat', 'success');
            flashAndRedirect('Goat deleted.', 'index.php?section=goats');
        } catch (PDOException $e) {
            logActivity($pdo, $userId, $userEmail, 'delete_goat', 'failed');
            flashAndRedirect('This goat has breeding records and cannot be deleted.', 'index.php?section=goats');
        }
    }

    // Fetch list
    $goats = $pdo->query("SELECT * FROM goats ORDER BY goat_id DESC")->fetchAll(PDO::FETCH_ASSOC);
}

// ------------------------------------------------------------
// BREEDING
// ------------------------------------------------------------
if ($section === 'breeding') {

    // Record a breeding
    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $sireId = (int)($_POST['sire_id'] ?? 0);
        $damId  = (int)($_POST['dam_id'] ?? 0);

        $stmt = $pdo->prepare("SELECT goat_id FROM goats WHERE goat_id = ? AND goat_sex = ?");
        $stmt->execute([$sireId, 'Male']);
        $sireOk = (bool)$stmt->fetch();
        $stmt->execute([$damId, 'Female']);
        $damOk = (bool)$stmt->fetch();

        if (!$sireOk || !$damOk) {
            flashAndRedirect('Please choose a valid male sire and female dam.', 'index.php?section=breeding&action=create');
        }

        $stmt = $pdo->prepare("INSERT INTO breeding (sire_id, dam_id, user_id) VALUES (?,?,?)");
        $stmt->execute([$sireId, $damId, $userId]);

        logActivity($pdo, $userId, $userEmail, 'create_breeding', 'success');
        flashAndRedirect('Breeding recorded successfully.', 'index.php?section=breeding');
    }

    // Record kidding (birth) — POST only
    if ($action === 'kidding' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $breedingId = (int)($_POST['breeding_id'] ?? 0);

        $stmt = $pdo->prepare("
            UPDATE breeding
            SET breeding_kidding_date = NOW()
            WHERE breeding_id = ? AND breeding_kidding_date IS NULL
        ");
        $stmt->execute([$breedingId]);

        logActivity($pdo, $userId, $userEmail, 'record_kidding', 'success');
        flashAndRedirect('Kidding recorded.', 'index.php?section=breeding');
    }

    // Dropdown data
    $sires = $pdo->query("SELECT goat_id, goat_tag_number, goat_breed FROM goats WHERE goat_sex = 'Male' ORDER BY goat_tag_number")->fetchAll(PDO::FETCH_ASSOC);
    $dams  = $pdo->query("SELECT goat_id, goat_tag_number, goat_breed FROM goats WHERE goat_sex = 'Female' ORDER BY goat_tag_number")->fetchAll(PDO::FETCH_ASSOC);

    // Breeding records
    $breedings = $pdo->query("
        SELECT
            b.breeding_id,
            b.breeding_date,
            b.breeding_kidding_date,
            sire.goat_tag_number AS sire_tag,
            sire.goat_breed      AS sire_breed,
            dam.goat_tag_number  AS dam_tag,
            dam.goat_breed       AS dam_breed,
            u.user_username
        FROM breeding b
        INNER JOIN goats sire ON b.sire_id = sire.goat_id
        INNER JOIN goats dam  ON b.dam_id  = dam.goat_id
        INNER JOIN users u    ON b.user_id = u.user_id
        ORDER BY b.breeding_id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Goat Management</title>
</head>
<body>
    <h1>Goat Management System</h1>
    <nav>
        <a href="index.php?section=goats">Goats</a>
        <a href="index.php?section=breeding">Breeding</a>
    </nav>
    <hr>

<?php if ($section === 'goats'): ?>
    <h1>Goats</h1>
    <p><a href="index.php?section=goats&action=create">Add Goat</a></p>

    <?php if ($action === 'create'): ?>
        <h2>Add Goat</h2>
        <form method="POST" enctype="multipart/form-data">
            <p>
                <label>Tag Number</label><br>
                <input type="text" name="goat_tag_number" maxlength="20" required>
            </p>
            <p>
                <label>Breed</label><br>
                <input type="text" name="goat_breed" maxlength="50" required>
            </p>
            <p>
                <label>Sex</label><br>
                <select name="goat_sex" required>
                    <option value="">-- Select Sex --</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                </select>
            </p>
            <p>
                <label>Birth Date</label><br>
                <input type="date" name="goat_birth_date" max="<?= date('Y-m-d') ?>" required>
            </p>
            <p>
                <label>Photo (JPG, PNG or WEBP, max 2 MB)</label><br>
                <input type="file" name="goat_photo" accept="image/jpeg,image/png,image/webp">
            </p>
            <button type="submit">Save</button>
            <a href="index.php?section=goats">Cancel</a>
        </form>

    <?php elseif ($action === 'update'): ?>
        <h2>Update Goat</h2>
        <form method="POST" enctype="multipart/form-data">
            <p>
                <label>Tag Number</label><br>
                <input type="text" name="goat_tag_number" maxlength="20"
                       value="<?= htmlspecialchars($goat['goat_tag_number']) ?>" required>
            </p>
            <p>
                <label>Breed</label><br>
                <input type="text" name="goat_breed" maxlength="50"
                       value="<?= htmlspecialchars($goat['goat_breed']) ?>" required>
            </p>
            <p>
                <label>Sex</label><br>
                <select name="goat_sex" required>
                    <option value="Male" <?= $goat['goat_sex'] === 'Male' ? 'selected' : '' ?>>Male</option>
                    <option value="Female" <?= $goat['goat_sex'] === 'Female' ? 'selected' : '' ?>>Female</option>
                </select>
            </p>
            <p>
                <label>Birth Date</label><br>
                <input type="date" name="goat_birth_date" max="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($goat['goat_birth_date']) ?>" required>
            </p>
            <p>
                <label>Photo</label><br>
                <?php if ($goat['goat_photo']): ?>
                    <img src="<?= htmlspecialchars($uploadUrl . $goat['goat_photo']) ?>"
                         alt="Photo of goat <?= htmlspecialchars($goat['goat_tag_number']) ?>"
                         width="150"><br>
                    <label>
                        <input type="checkbox" name="remove_photo" value="1"> Remove current photo
                    </label><br>
                    <label>Replace with:</label><br>
                <?php else: ?>
                    <em>No photo yet.</em><br>
                <?php endif; ?>
                <input type="file" name="goat_photo" accept="image/jpeg,image/png,image/webp">
            </p>
            <button type="submit">Update</button>
            <a href="index.php?section=goats">Cancel</a>
        </form>

    <?php else: ?>
        <table border="1" cellpadding="5">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Photo</th>
                    <th>Tag Number</th>
                    <th>Breed</th>
                    <th>Sex</th>
                    <th>Birth Date</th>
                    <th>Created At</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($goats as $g): ?>
                <tr>
                    <td><?= htmlspecialchars($g['goat_id']) ?></td>
                    <td>
                        <?php if ($g['goat_photo']): ?>
                            <img src="<?= htmlspecialchars($uploadUrl . $g['goat_photo']) ?>"
                                 alt="Photo of goat <?= htmlspecialchars($g['goat_tag_number']) ?>"
                                 width="60" height="60" style="object-fit:cover;">
                        <?php else: ?>
                            No photo
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($g['goat_tag_number']) ?></td>
                    <td><?= htmlspecialchars($g['goat_breed']) ?></td>
                    <td><?= htmlspecialchars($g['goat_sex']) ?></td>
                    <td><?= htmlspecialchars($g['goat_birth_date']) ?></td>
                    <td><?= htmlspecialchars($g['goat_created_at']) ?></td>
                    <td>
                        <a href="index.php?section=goats&action=update&id=<?= (int)$g['goat_id'] ?>">Edit</a>
                        |
                        <form method="POST" action="index.php?section=goats&action=delete"
                              style="display:inline;"
                              onsubmit="return confirm('Delete this goat?');">
                            <input type="hidden" name="goat_id" value="<?= (int)$g['goat_id'] ?>">
                            <button type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>

<?php if ($section === 'breeding'): ?>
    <h1>Breeding</h1>
    <p><a href="index.php?section=breeding&action=create">Record Breeding</a></p>

    <?php if ($action === 'create'): ?>
        <h2>Record Breeding</h2>
        <form method="POST">
            <p>
                <label>Sire (Male)</label><br>
                <select name="sire_id" required>
                    <option value="">-- Select Sire --</option>
                    <?php foreach ($sires as $s): ?>
                        <option value="<?= (int)$s['goat_id'] ?>">
                            <?= htmlspecialchars($s['goat_tag_number'] . ' - ' . $s['goat_breed']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label>Dam (Female)</label><br>
                <select name="dam_id" required>
                    <option value="">-- Select Dam --</option>
                    <?php foreach ($dams as $d): ?>
                        <option value="<?= (int)$d['goat_id'] ?>">
                            <?= htmlspecialchars($d['goat_tag_number'] . ' - ' . $d['goat_breed']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <button type="submit">Save</button>
            <a href="index.php?section=breeding">Cancel</a>
        </form>
    <?php endif; ?>

    <h2>Breeding Records</h2>
    <table border="1" cellpadding="5">
        <thead>
            <tr>
                <th>ID</th>
                <th>Sire</th>
                <th>Dam</th>
                <th>Recorded By</th>
                <th>Breeding Date</th>
                <th>Kidding Date</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($breedings as $b): ?>
            <tr>
                <td><?= htmlspecialchars($b['breeding_id']) ?></td>
                <td><?= htmlspecialchars($b['sire_tag'] . ' - ' . $b['sire_breed']) ?></td>
                <td><?= htmlspecialchars($b['dam_tag'] . ' - ' . $b['dam_breed']) ?></td>
                <td><?= htmlspecialchars($b['user_username']) ?></td>
                <td><?= htmlspecialchars($b['breeding_date']) ?></td>
                <td>
                    <?= $b['breeding_kidding_date']
                        ? htmlspecialchars($b['breeding_kidding_date'])
                        : 'Not yet' ?>
                </td>
                <td>
                    <?php if (!$b['breeding_kidding_date']): ?>
                        <form method="POST" action="index.php?section=breeding&action=kidding"
                              style="display:inline;"
                              onsubmit="return confirm('Record kidding for this breeding?');">
                            <input type="hidden" name="breeding_id" value="<?= (int)$b['breeding_id'] ?>">
                            <button type="submit">Record Kidding</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

    <p><a href="../auth/signout.php">Sign out</a></p>

<?php if (isset($_SESSION['alert'])): ?>
    <script>
        alert(<?= json_encode($_SESSION['alert']) ?>);
    </script>
    <?php unset($_SESSION['alert']); ?>
<?php endif; ?>
</body>
</html>