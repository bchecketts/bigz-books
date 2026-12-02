#!/usr/bin/php
<?php

/**
 * Schwab Pledged Asset Line interest for November, $2,720.98 (the user, from Schwab, 2026-12-02), charged 2026-11-23
 * like the earlier months (2026-11-15-schwab-pledged-asset-line.php): Interest Paid against the line, split 59/22/19
 * over 148/146/152 Johnson Dr.
 *
 * OUTCOME: run 2026-12-02; Journal entry #4620, Schwab line balance $489,407.08 (before the November payment).
 *
 *   php maint/oneoff/2026-12-02-schwab-november-interest.php [--post]
 */

require_once __DIR__.'/../../app/common.php';

const TAG = '[Schwab pledged asset line]';
const DATE = '2026-11-23';
const INTEREST = 272098;
const SPLIT = ['148 Johnson Dr' => 0.59, '146 Johnson Dr' => 0.22, '152 Johnson Dr' => 0.19];

$qbo = app::qbo();
$line = $qbo->query("SELECT * FROM Account WHERE Name = 'Schwab Pledged Asset Line'")['Account'][0];
$interestAccount = $qbo->query("SELECT * FROM Account WHERE Name = 'Interest Paid'")['Account'][0]['Id'];
$existing = array_filter($qbo->query("SELECT * FROM JournalEntry WHERE TxnDate >= '2026-11-01' MAXRESULTS 1000")['JournalEntry'] ?? [],
    fn ($entry) => str_contains($entry['PrivateNote'] ?? '', TAG.' interest'));
if ($existing) {
    fwrite(STDERR, 'Already in QuickBooks: #'.implode(', #', array_column($existing, 'Id'))."; nothing changed\n");
    exit(1);
}

// Cents per property; the last takes the rounding
$shares = [];
$left = INTEREST;
foreach (SPLIT as $class => $share) {
    $shares[$class] = $class == array_key_last(SPLIT) ? $left : (int) round(INTEREST * $share);
    $left -= $shares[$class];
}
$lines = [];
foreach ($shares as $className => $cents) {
    $classId = $qbo->query("SELECT * FROM Class WHERE Name = '{$className}'")['Class'][0]['Id'];
    printf("  %-16s %9.2f\n", $className, $cents / 100);
    foreach ([['Debit', $interestAccount, ['ClassRef' => ['value' => $classId]]], ['Credit', $line['Id'], []]] as [$posting, $account, $extra]) {
        $lines[] = ['Amount' => $cents / 100, 'DetailType' => 'JournalEntryLineDetail', 'Description' => 'Schwab pledged asset line interest',
            'JournalEntryLineDetail' => ['PostingType' => $posting, 'AccountRef' => ['value' => $account]] + $extra];
    }
}
printf("Journal entry %s: Interest Paid %.2f against the Schwab line (now %.2f, after %.2f)\n", DATE, INTEREST / 100,
    -$line['CurrentBalance'], -$line['CurrentBalance'] + INTEREST / 100);
if (!cliOption('post')) {
    echo "Preview: run with --post to save\n";
    exit;
}
$entry = $qbo->create('JournalEntry', ['TxnDate' => DATE, 'PrivateNote' => TAG.' interest', 'Line' => $lines]);
echo "Journal entry #{$entry['Id']}; line balance ".$qbo->get("account/{$line['Id']}")['Account']['CurrentBalance']."\n";
