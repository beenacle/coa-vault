<?php
/**
 * Standalone check for Normalize::size_token() — the key a certificate is stored under
 * and the key a shopper's selected variation is matched with. No WordPress needed.
 *
 *   php tests/size-token-test.php
 *
 * Exits non-zero on any failure. tests/ is excluded from the release zip (.distignore).
 */

declare(strict_types=1);

namespace {
    function apply_filters($hook, $value, ...$args) { return $value; }
    function get_option($name, $default = false) { return $default; }

    require dirname(__DIR__) . '/src/Support/Normalize.php';

    use CoaVault\Support\Normalize;

    $cases = [
        // Plain sizes.
        ['5', '5mg'], ['5 MG', '5mg'], ['10 mg', '10mg'], ['10-mg', '10mg'], ['1,000mg', '1000mg'],
        ['.5mg', '0.5mg'], ['1.5g', '1.5g'], ['10 IU', '10iu'], ['10ml', '10ml'], ['5mg/vial', '5mg'],
        // Global-attribute term slugs: WordPress turns "2.5 mg" into "2-5-mg".
        ['2-5-mg', '2.5mg'], ['0-5mg', '0.5mg'], ['2.5 mg', '2.5mg'], ['2mg', '2mg'],
        // Microgram spellings are mcg, never mg.
        ['500µg', '500mcg'], ['500 μg', '500mcg'], ['500 ug', '500mcg'], ['500 mcg', '500mcg'],
        // Multi-packs keep their count; a lone "1 x" is just the size.
        ['10 vials x 5mg', '10x5mg'], ['10-vials-x-5mg', '10x5mg'], ['2 x 5mg', '2x5mg'],
        ['3 pack 10mg', '3x10mg'], ['1 x 10mg', '10mg'],
        // The number carrying the unit wins over a bare one before it.
        ['Tirzepatide 10mg', '10mg'], ['v2 10mg', '10mg'],
        // Unrecognized unit → mg; no number → kept as a label.
        ['30 caps', '30mg'], ['Large', 'large'],
    ];

    $dates = [
        ['05/05/2026', '2026-05-05'], // same either way — not ambiguous
        ['06/04/2026', null],         // ambiguous, no order set
        ['25/03/2026', '2026-03-25'],
    ];

    // Display order: whole-product first, masses by weight, then other units, then labels.
    $order_in   = ['10mg', '', '1g', '500mcg', '2.5mg', '10ml', '2x5mg', 'large', '5mg'];
    $order_want = ['', '500mcg', '2.5mg', '5mg', '2x5mg', '10mg', '1g', '10ml', 'large'];

    $fail = 0;
    $sorted = $order_in;
    usort($sorted, static fn ($a, $b) => Normalize::size_sort_key($a) <=> Normalize::size_sort_key($b));
    $ok = $sorted === $order_want;
    $fail += $ok ? 0 : 1;
    printf("  %s  sort %s\n", $ok ? 'PASS' : 'FAIL', implode(', ', array_map(static fn ($t) => $t === '' ? '(all)' : $t, $sorted)));
    foreach ($cases as [$in, $want]) {
        $got = Normalize::size_token($in);
        $ok  = $got === $want;
        $fail += $ok ? 0 : 1;
        printf("  %s  size %-18s -> %-8s %s\n", $ok ? 'PASS' : 'FAIL', json_encode($in, JSON_UNESCAPED_UNICODE), $got, $ok ? '' : "(want {$want})");
    }
    foreach ($dates as [$in, $want]) {
        $got = Normalize::date($in)[0];
        $ok  = $got === $want;
        $fail += $ok ? 0 : 1;
        printf("  %s  date %-18s -> %s\n", $ok ? 'PASS' : 'FAIL', $in, json_encode($got));
    }

    echo $fail === 0 ? "\nAll checks passed.\n" : "\n{$fail} check(s) failed.\n";
    exit($fail === 0 ? 0 : 1);
}
