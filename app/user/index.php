<?php
require_once '../../config/config.php';

requireRole('user');

// Goat photos (uploaded by the manager)
$uploadUrl = BASE_URL . '/uploads/goats/';

// Age of a goat from its birth date
function goatAge($birthDate){
    $diff = (new DateTime($birthDate))->diff(new DateTime());

    if($diff->y > 0){
        return $diff->y . ' yr' . ($diff->y > 1 ? 's' : '')
            . ($diff->m > 0 ? ' ' . $diff->m . ' mo' : '');
    }

    return $diff->m . ' mo';
}

//----------------------------------
// Select goat
//----------------------------------
if($_SERVER['REQUEST_METHOD'] === 'POST'){

    $action = $_POST['action'] ?? '';

    // Clear the selected goat (cancel the pending selection)
    if($action === 'clear'){
        $stmt = $pdo->prepare("
            DELETE FROM breeding_requests
            WHERE user_id = ?
              AND request_status = 'pending'
        ");

        $stmt->execute([$_SESSION['user_id']]);
    }

    // Select a goat (only one goat can be selected)
    if($action === 'select'){
        $goatId = (int)($_POST['goat_id'] ?? 0);

        $stmt = $pdo->prepare("
            SELECT
                goat_id,
                goat_sex
            FROM goats
            WHERE goat_id = ?
            LIMIT 1
        ");

        $stmt->execute([$goatId]);

        $selected = $stmt->fetch(PDO::FETCH_ASSOC);

        if($selected){
            $canSelect = true;

            // A female goat with a meetup without a kidding date cannot be selected
            if($selected['goat_sex'] === 'Female'){
                $stmt = $pdo->prepare("
                    SELECT meetup_id
                    FROM meetup
                    WHERE dam_id = ?
                      AND meetup_kidding_date IS NULL
                    LIMIT 1
                ");

                $stmt->execute([$goatId]);

                if($stmt->fetch()){
                    $canSelect = false;
                }
            }

            // A goat already selected by another user cannot be selected
            if($canSelect){
                $stmt = $pdo->prepare("
                    SELECT request_id
                    FROM breeding_requests
                    WHERE goat_id = ?
                      AND request_status = 'pending'
                      AND user_id <> ?
                    LIMIT 1
                ");

                $stmt->execute([$goatId, $_SESSION['user_id']]);

                if($stmt->fetch()){
                    $canSelect = false;
                }
            }

            if($canSelect){

                // One goat per user: replace the previous selection
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    DELETE FROM breeding_requests
                    WHERE user_id = ?
                      AND request_status = 'pending'
                ");

                $stmt->execute([$_SESSION['user_id']]);

                $stmt = $pdo->prepare("
                    INSERT INTO breeding_requests (
                        user_id,
                        goat_id
                    )
                    VALUES (?,?)
                ");

                $stmt->execute([
                    $_SESSION['user_id'],
                    (int) $selected['goat_id']
                ]);

                $pdo->commit();
            }
        }
    }

    header("Location: index.php");
    exit;
}

//----------------------------------
// Goats
//----------------------------------

// Herd summary
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_goats,
        SUM(goat_sex = 'Male') AS total_males,
        SUM(goat_sex = 'Female') AS total_females
    FROM goats
")->fetch(PDO::FETCH_ASSOC);

$totalGoats = (int) $stats['total_goats'];
$totalMales = (int) $stats['total_males'];
$totalFemales = (int) $stats['total_females'];

// All goats
$goats = $pdo->query("
    SELECT
        goat_id,
        goat_tag_number,
        goat_breed,
        goat_sex,
        goat_birth_date,
        goat_photo,
        (
            SELECT COUNT(*)
            FROM meetup
            WHERE meetup.dam_id = goats.goat_id
              AND meetup.meetup_kidding_date IS NULL
        ) AS pending_count
    FROM goats
    ORDER BY goat_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Selected goat
$stmt = $pdo->prepare("
    SELECT goat_id
    FROM breeding_requests
    WHERE user_id = ?
      AND request_status = 'pending'
    LIMIT 1
");

$stmt->execute([$_SESSION['user_id']]);

$selectedGoatId = (int) $stmt->fetchColumn();

// Goats already selected by other users
$stmt = $pdo->prepare("
    SELECT goat_id
    FROM breeding_requests
    WHERE request_status = 'pending'
      AND user_id <> ?
");

$stmt->execute([$_SESSION['user_id']]);

$takenIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
$selectedGoat = 'None';

foreach($goats as $goat){
    if($goat['goat_id'] == $selectedGoatId){
        $selectedGoat = $goat['goat_tag_number'] . ' - ' . $goat['goat_breed'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MEEEEETup</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/style.css">
</head>
<body>
    <h1>MEEEEETup</h1>
    <nav>
        <a href="index.php">Goats</a>
        <a href="../auth/signout.php">Sign out</a>
    </nav>
    <hr>

    <h1>Goats</h1>

    <p>
        Total: <?= $totalGoats ?>
        | Males: <?= $totalMales ?>
        | Females: <?= $totalFemales ?>
    </p>

    <p>
        Selected Goat: <?= htmlspecialchars($selectedGoat) ?>
    </p>

    <?php if($selectedGoatId): ?>
        <form method="POST">
            <input type="hidden" name="action" value="clear">
            <button type="submit">Clear Selection</button>
        </form>
    <?php endif; ?>

    <p>
        <label>Search Breed: </label>
        <input type="text" id="goatSearch">
    </p>

    <table cellpadding="5" id="goatTable">
        <thead>
            <tr>
                <th>ID</th>
                <th>Photo</th>
                <th>Tag Number</th>
                <th>Breed</th>
                <th>Sex</th>
                <th>Birth Date</th>
                <th>Age</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($goats as $goat): ?>
            <tr>
                <td>
                    <?= htmlspecialchars($goat['goat_id']) ?>
                </td>
                <td>
                    <?php if($goat['goat_photo']): ?>
                        <a href="<?= htmlspecialchars($uploadUrl . $goat['goat_photo']) ?>" target="_blank">
                            <img src="<?= htmlspecialchars($uploadUrl . $goat['goat_photo']) ?>"
                                 alt="Photo of goat <?= htmlspecialchars($goat['goat_tag_number']) ?>"
                                 width="80">
                        </a>
                    <?php else: ?>
                        No photo
                    <?php endif; ?>
                </td>
                <td>
                    <?= htmlspecialchars($goat['goat_tag_number']) ?>
                </td>
                <td>
                    <?= htmlspecialchars($goat['goat_breed']) ?>
                </td>
                <td>
                    <?= htmlspecialchars($goat['goat_sex']) ?>
                </td>
                <td>
                    <?= htmlspecialchars($goat['goat_birth_date']) ?>
                </td>
                <td>
                    <?= htmlspecialchars(goatAge($goat['goat_birth_date'])) ?>
                </td>
                <td>
                    <?php if($goat['goat_id'] == $selectedGoatId): ?>
                        Selected
                    <?php elseif(in_array($goat['goat_id'], $takenIds)): ?>
                        Already selected by another user
                    <?php elseif($goat['goat_sex'] === 'Female' && $goat['pending_count'] > 0): ?>
                        Has pending meetup
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="action" value="select">
                            <input type="hidden" name="goat_id" value="<?= $goat['goat_id'] ?>">
                            <button type="submit">Select</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <script>
        // Filter the goats table by breed while typing
        document.getElementById('goatSearch').addEventListener('input', function () {
            var term = this.value.toLowerCase();
            var rows = document.querySelectorAll('#goatTable tbody tr');

            rows.forEach(function (row) {
                var breed = row.cells[3].textContent.toLowerCase();

                row.style.display = breed.includes(term) ? '' : 'none';
            });
        });
    </script>

</body>
</html>