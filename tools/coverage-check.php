<?php

// Usage : php tools/coverage-check.php var/coverage/clover.xml 70
$file = $argv[1] ?? 'var/coverage/clover.xml';
$minimum = (float) ($argv[2] ?? 70);

if (!is_file($file)) {
    fwrite(STDERR, sprintf("Rapport de couverture introuvable : %s\n", $file));
    exit(2);
}

$metrics = simplexml_load_file($file)->project->metrics;
$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = $statements > 0 ? round($covered / $statements * 100, 2) : 100.0;

printf("Couverture des instructions : %.2f %% (seuil : %.2f %%)\n", $percent, $minimum);

exit($percent >= $minimum ? 0 : 1);
