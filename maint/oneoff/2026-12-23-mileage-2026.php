#!/usr/bin/php
<?php

/**
 * 2026 mileage to the rentals, reimbursed to the owner: 1,392.5 miles at the IRS 2026 rate of 72.5 cents = $1,009.56,
 * from the cars' trip log (../documents/mileage/: the export and 2026-property-trips.csv, 159 visits to the rentals,
 * Home Depot and Lowe's). Paid by a transfer from First American to the owner's Wells Fargo account (2026-12-23).
 * One expense from First American, payee Brandon Checketts (vendor), Car & Truck, split by class: each property's own
 * miles (all of Johnson Dr on 148 Johnson Dr, the user's choice: GPS can't tell the three houses apart; Lakeside by the
 * GPS address; Deni Ct over its four units by rent, the building convention), with
 * the store trips (221.3 miles) spread in proportion. The trip list (CSV) is attached. Match the transfer to it in the bank
 * feed when it clears.
 *
 * OUTCOME: run 2026-12-23; Expense #4658, trip list attached (Attachable #1000000011).
 *
 *   php maint/oneoff/2026-12-23-mileage-2026.php [--post]
 */

require_once __DIR__.'/../../app/common.php';

const FIRST_AMERICAN = 'First American Bank & Trust xx0207';
const VENDOR_ID = '64';
const DATE = '2026-12-23';
const MEMO = 'Reimburse WF for 2026 mileage to the rentals: 1,392.5 mi at 72.5 cents (trip log, ../documents/mileage)';
// Cents by class (full name)
const SPLIT = [
    '1020 Tuxedo Ln.' => 64822,
    '148 Johnson Dr' => 24721,
    '1020-1026 Deni Ct:1020 Deni Ct.' => 2487,
    '1020-1026 Deni Ct:1022 Deni Ct' => 1066,
    '1020-1026 Deni Ct:1024 Deni Ct' => 2487,
    '1020-1026 Deni Ct:1026 Deni Ct' => 2132,
    '2060 Lakeside Dr' => 2224,
    '2070 Lakeside Dr' => 1017,
];
const TOTAL = 100956;
const TRIP_LIST = __DIR__.'/../../../documents/mileage/2026-property-trips.csv';

$qbo = app::qbo();
if (!is_readable(TRIP_LIST)) {
    fwrite(STDERR, 'No trip list at '.TRIP_LIST."\n");
    exit(1);
}
if (array_sum(SPLIT) != TOTAL) {
    fwrite(STDERR, "Split doesn't add up\n");
    exit(1);
}
$bank = $qbo->query("SELECT * FROM Account WHERE Name = '".FIRST_AMERICAN."'")['Account'][0]['Id'];
$car = $qbo->query("SELECT * FROM Account WHERE FullyQualifiedName = 'Car & Truck'")['Account'][0]['Id'];
$classIds = [];
foreach ($qbo->query("SELECT * FROM Class MAXRESULTS 500")['Class'] as $class) {
    $classIds[$class['FullyQualifiedName']] = $class['Id'];
}
$existing = array_filter($qbo->query("SELECT * FROM Purchase WHERE TxnDate >= '2026-12-01' MAXRESULTS 1000")['Purchase'] ?? [],
    fn ($purchase) => str_contains($purchase['PrivateNote'] ?? '', 'mileage') || abs((float) $purchase['TotalAmt'] - TOTAL / 100) < 0.01);
if ($existing) {
    fwrite(STDERR, 'Already in QuickBooks: #'.implode(', #', array_column($existing, 'Id'))."; nothing changed\n");
    exit(1);
}

$lines = [];
foreach (SPLIT as $className => $cents) {
    if (!isset($classIds[$className])) {
        fwrite(STDERR, "No class {$className}\n");
        exit(1);
    }
    printf("  %-34s %8.2f\n", $className, $cents / 100);
    $lines[] = ['Amount' => $cents / 100, 'DetailType' => 'AccountBasedExpenseLineDetail', 'Description' => '2026 mileage',
        'AccountBasedExpenseLineDetail' => ['AccountRef' => ['value' => $car], 'ClassRef' => ['value' => $classIds[$className]]]];
}
printf("Expense %s -%.2f from %s: Brandon Checketts (vendor), Car & Truck\n  memo: %s\n", DATE, TOTAL / 100, FIRST_AMERICAN, MEMO);
if (!cliOption('post')) {
    echo "Preview: run with --post to save\n";
    exit;
}
$purchase = $qbo->create('Purchase', ['TxnDate' => DATE, 'PaymentType' => 'Cash', 'AccountRef' => ['value' => $bank],
    'EntityRef' => ['value' => VENDOR_ID, 'type' => 'Vendor'], 'PrivateNote' => MEMO, 'Line' => $lines]);
$attachable = $qbo->attach('Purchase', $purchase['Id'], '2026-property-trips.csv', 'text/csv', (string) file_get_contents(TRIP_LIST), false);
echo "Expense #{$purchase['Id']}, trip list attached (#{$attachable['Id']})\n";
