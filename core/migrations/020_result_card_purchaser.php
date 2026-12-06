<?php
/**
 * Migration 020 — record WHO paid for a result card.
 *
 * A card already belongs to the CHILD (`result_cards.student_id`), which is what
 * makes a parent purchase and a child purchase the same thing: one pool per
 * learner, spendable by either portal. What was missing is provenance — the
 * parent portal could not tell a card the child bought from one it had bought
 * itself, and vice-versa.
 *
 * `bought_by_type` / `bought_by_id` are descriptive only. Access is still decided
 * purely by `student_id`, term and session, so no existing row changes meaning.
 */
return function (PDO $pdo): void {
    $cols = [];
    foreach ($pdo->query("SHOW COLUMNS FROM result_cards") as $c) {
        $cols[$c['Field']] = true;
    }

    if (!isset($cols['bought_by_type'])) {
        $pdo->exec("ALTER TABLE result_cards
                    ADD COLUMN bought_by_type ENUM('Student','Parent','Admin') NULL DEFAULT NULL AFTER payment_method");
        echo "  + result_cards.bought_by_type\n";
    }
    if (!isset($cols['bought_by_id'])) {
        $pdo->exec("ALTER TABLE result_cards
                    ADD COLUMN bought_by_id INT NULL DEFAULT NULL AFTER bought_by_type");
        echo "  + result_cards.bought_by_id\n";
    }

    // The payment row is created when the parent/learner STARTS the payment and
    // settles later in a different request, so it has to carry the payer too.
    $txCols = [];
    foreach ($pdo->query("SHOW COLUMNS FROM payment_transactions") as $c) {
        $txCols[$c['Field']] = true;
    }
    if (!isset($txCols['bought_by_type'])) {
        $pdo->exec("ALTER TABLE payment_transactions
                    ADD COLUMN bought_by_type ENUM('Student','Parent','Admin') NULL DEFAULT NULL AFTER purpose");
        echo "  + payment_transactions.bought_by_type\n";
    }
    if (!isset($txCols['bought_by_id'])) {
        $pdo->exec("ALTER TABLE payment_transactions
                    ADD COLUMN bought_by_id INT NULL DEFAULT NULL AFTER bought_by_type");
        echo "  + payment_transactions.bought_by_id\n";
    }

    // Backfill: a card with no payment transaction was almost certainly issued
    // from the student wallet, so attribute it to the learner.
    $pdo->exec("UPDATE result_cards
                   SET bought_by_type = 'Student', bought_by_id = student_id
                 WHERE bought_by_type IS NULL AND student_id IS NOT NULL");
    echo "  ~ backfilled purchaser for existing cards\n";
};
