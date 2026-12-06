<?php 
$target = __DIR__ . '/../../core/functions.php';
echo "FULL PATH: " . realpath($target) . "\n";
if (file_exists($target)) {
    echo "FILE EXISTS\n";
} else {
    echo "FILE MISSING\n";
}
?>
