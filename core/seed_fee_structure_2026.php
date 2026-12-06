<?php
/**
 * Seed: official 2026/2027 fee breakdown from the school's printed sheet.
 *
 * Nursery & Primary (new intake)  → ₦70,000 items + ₦44,000 other wears = ₦114,000
 * Secondary JSS 1-3 & SS 1-3      → ₦93,000 items + ₦44,000 other wears = ₦133,000
 *
 * Creates clean fee categories (the old list had many duplicates and did not
 * match the printed line items at all), then one structure per class for the
 * active session/term, plus the matching student_fees_ledger rows so parents
 * and students can actually pay.
 *
 * Idempotent: re-running updates amounts in place instead of duplicating.
 *
 * Run:  php core/seed_fee_structure_2026.php
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/functions.php';

$db  = new Database();
$pdo = $db->pdo();

$session = activeSession();

/*
 * A full academic year is billed in three terms. Every class gets one
 * structure + one ledger row per term, so a parent can pay First, Second and
 * Third Term separately and each keeps its own balance.
 *
 * An Admission Form is a ONE-OFF charge — it is only billed in the First Term
 * of a session, otherwise a parent would pay ₦2,000/₦3,000 three times.
 */
$terms = ['First Term', 'Second Term', 'Third Term'];
echo "Seeding fees for {$session} across " . implode(', ', $terms) . "\n";

/* ------------------------------------------------------------------
 * 1. Categories + amounts, exactly as printed on the sheet.
 *    `group` is only for readability in the UI breakdown.
 * ------------------------------------------------------------------ */
// Ordered so the portal shows them in sheet order.
$nurseryPrimary = [
    'Tuition Fee'            => 25000,
    'Admission Form'         => 2000,
    'Report Card'            => 3000,
    'Development Fee'        => 2000,
    'P.T.A / Exams'          => 5000,
    'Lesson Fees'            => 3000,
    'Extra Activities'       => 10000,
    'Medical Fee'            => 2000,
    'Toiletries'             => 2000,
    'School Uniform'         => 16000,
];

$secondary = [
    'Tuition Fee'            => 40000,
    'Admission Form'         => 3000,
    'P.T.A / Exams'          => 3000,
    'Lesson Fees'            => 5000,
    'Extra Activities'       => 10000,
    'Medical Fee'            => 2000,
    'Toiletries'             => 2000,
    'School Uniform'         => 18000,
    'School Socks (Navy)'    => 1500,
    'School Beret (Navy)'    => 3500,
];

// "Other School Wears" — same for both levels, billed separately on the sheet.
$otherWears = [
    'Sport Wear'             => 8000,
    'Cardigan'               => 13000,
    'Tracksuit'              => 18000,
    'Polo Shirt'             => 5000,
];

/* ------------------------------------------------------------------
 * 2. Ensure every category exists (case-insensitive) and return its id.
 * ------------------------------------------------------------------ */
$catId = [];
$find  = $pdo->prepare("SELECT id FROM fee_categories WHERE LOWER(category_name) = LOWER(?) LIMIT 1");
$ins   = $pdo->prepare("INSERT INTO fee_categories (category_name) VALUES (?)");
foreach (array_merge($nurseryPrimary, $secondary, $otherWears) as $name => $_) {
    $find->execute([$name]);
    $id = $find->fetchColumn();
    if (!$id) {
        $ins->execute([$name]);
        $id = (int) $pdo->lastInsertId();
    }
    $catId[$name] = (int) $id;
}
echo "Categories ready: " . count($catId) . "\n";

/* ------------------------------------------------------------------
 * 3. Create/refresh one structure per class and bill every student.
 * ------------------------------------------------------------------ */
$classes = $pdo->query("SELECT id, class_name, section FROM classes ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

$created = $updated = $billed = 0;

foreach ($terms as $term) {

    echo "\n=== {$term} ===\n";

    foreach ($classes as $c) {
        $isSecondary = stripos((string) $c['section'], 'Secondary') !== false;
        $items = $isSecondary ? $secondary : $nurseryPrimary;

        /*
         * ADMISSION FORM is a ONE-OFF charge per session: it only appears in
         * the First Term. Second/Third Term structures carry the same recurring
         * items (tuition, uniform, wears …) but without it.
         */
        if ($term !== 'First Term') {
            unset($items['Admission Form']);
        }

        // "Other School Wears" are added to the billed total so the ledger matches
        // the GRAND TOTAL on the sheet.
        $lines = $items + $otherWears;

        /*
         * The printed SUB-TOTAL / GRAND-TOTAL is the amount the school actually
         * charges, so it is used as the authoritative figure.
         *
         * The Secondary sheet prints SUB-TOTAL ₦93,000 but its listed line items
         * only add up to ₦88,000 — a ₦5,000 gap in the document itself. Rather than
         * silently over- or under-charge, we meet the printed SUB-TOTAL with an
         * explicit balancing line so every naira is visible on the portal.
         *
         * GRAND TOTALS (confirmed by the school 2026-11-19):
         *   Nursery/Primary  70,000 items + 44,000 wears = 114,000
         *   Secondary        93,000 items + 44,000 wears = 137,000
         * The sheet's printed "133,000" for Secondary is an arithmetic slip; the
         * correct figure is used.
         */
        $printedSubTotal = ($isSecondary ? 93000 : 70000) - ($term === 'First Term' ? 0 : ($isSecondary ? 3000 : 2000));
        $printedGrand    = ($isSecondary ? 137000 : 114000) - ($term === 'First Term' ? 0 : ($isSecondary ? 3000 : 2000));

        $itemsSum = array_sum($items);
        if ($itemsSum < $printedSubTotal) {
            $gapName = 'Other Charges';
            $lines[$gapName] = ($lines[$gapName] ?? 0) + ($printedSubTotal - $itemsSum);
            // Make sure the category exists for this balancing line.
            if (!isset($catId[$gapName])) {
                $gfind = $pdo->prepare("SELECT id FROM fee_categories WHERE LOWER(category_name) = LOWER(?) LIMIT 1");
                $gfind->execute([$gapName]);
                $gid = $gfind->fetchColumn();
                if (!$gid) {
                    $pdo->prepare("INSERT INTO fee_categories (category_name) VALUES (?)")->execute([$gapName]);
                    $gid = (int) $pdo->lastInsertId();
                }
                $catId[$gapName] = (int) $gid;
            }
        }

        $total = array_sum($lines);
        if ($total !== $printedGrand) {
            printf("  !! %s total is %s but expected %s — please check.\n",
                $c['class_name'], number_format($total), number_format($printedGrand));
        }

        // Find an existing structure for this class/session/term.
        $find = $pdo->prepare("SELECT id FROM fee_structures WHERE class_id = ? AND session = ? AND term = ? LIMIT 1");
        $find->execute([(int) $c['id'], $session, $term]);
        $structId = $find->fetchColumn();

        if ($structId) {
            $pdo->prepare("UPDATE fee_structures SET total_amount = ? WHERE id = ?")
                ->execute([$total, (int) $structId]);
            $pdo->prepare("DELETE FROM fee_structure_items WHERE structure_id = ?")->execute([(int) $structId]);
            $updated++;
        } else {
            $pdo->prepare("INSERT INTO fee_structures (class_id, session, term, total_amount) VALUES (?,?,?,?)")
                ->execute([(int) $c['id'], $session, $term, $total]);
            $structId = (int) $pdo->lastInsertId();
            $created++;
        }

        $itemIns = $pdo->prepare("INSERT INTO fee_structure_items (structure_id, category_id, amount) VALUES (?,?,?)");
        foreach ($lines as $name => $amount) {
            $itemIns->execute([(int) $structId, $catId[$name], $amount]);
        }

        // Bill every learner currently in this class.
        $studs = $pdo->prepare("
            SELECT s.id FROM students s
            JOIN student_academic sa ON sa.student_id = s.id
            WHERE sa.class_id = ? OR sa.current_class = ?
            GROUP BY s.id");
        $studs->execute([(int) $c['id'], (string) $c['class_name']]);
        $studentIds = $studs->fetchAll(PDO::FETCH_COLUMN) ?: [];

        foreach ($studentIds as $sid) {
            $check = $pdo->prepare("SELECT id FROM student_fees_ledger WHERE student_id = ? AND structure_id = ? LIMIT 1");
            $check->execute([(int) $sid, (int) $structId]);
            $ledgerId = $check->fetchColumn();

            if ($ledgerId) {
                // Keep any payments already made; just refresh what is due.
                $paidStmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid),0) FROM fee_payments WHERE ledger_id = ? AND status = 'Confirmed'");
                $paidStmt->execute([(int) $ledgerId]);
                $paid = (float) $paidStmt->fetchColumn();
                $balance = max(0.0, round($total - $paid, 2));
                $status = $paid <= 0 ? 'Unpaid' : ($balance <= 0 ? 'Paid' : 'Partial');
                $pdo->prepare("UPDATE student_fees_ledger SET total_due = ?, amount_paid = ?, balance = ?, status = ? WHERE id = ?")
                    ->execute([$total, $paid, $balance, $status, (int) $ledgerId]);
            } else {
                $pdo->prepare("INSERT INTO student_fees_ledger (student_id, structure_id, total_due, amount_paid, balance, status, uuid)
                               VALUES (?,?,?,0,?,'Unpaid',?)")
                    ->execute([(int) $sid, (int) $structId, $total, $total, app_uuid()]);
            }
            $billed++;
        }

        printf("  %-14s %8s  %s\n", $c['class_name'], number_format($total), $isSecondary ? 'Secondary' : 'Nursery/Primary');
    }
}

unset($term);

echo "\nStructures created: {$created} · updated: {$updated}\n";
echo "Ledger rows created/refreshed: {$billed}\n";
