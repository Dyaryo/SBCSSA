<?php

return [
    /*
    |--------------------------------------------------------------------------
    | POS / betting rules
    |--------------------------------------------------------------------------
    | All amounts are virtual credits. There is deliberately no cash-in,
    | cash-out or payment gateway configuration in this file.
    */
    // The house cut (plasada) withheld from the meron/wala pool at settlement,
    // in basis points. 500 = 5.00%, 600 = 6.00%, ..., 1000 = 10.00%: tune
    // per venue in the 6%-10% range. Both corners resolve to the same net pool.
    'plasada_bp' => (int) env('POS_PLASADA_BP', 500),

    'min_bet' => (int) env('POS_MIN_BET', 1),
    'max_bet' => (int) env('POS_MAX_BET', 100000),
    'max_bets_per_fight' => (int) env('POS_MAX_BETS_PER_FIGHT', 20),

    // A slip at or above this stake triggers the arena board's BIG BET flash.
    // The board receives the side only — never the amount, ticket or teller.
    'big_bet_threshold' => (int) env('POS_BIG_BET', 10000),

    // An active POS till below this balance is flagged for a top-up on the
    // supervisor dashboard, so tills are funded before the next event.
    'low_till_threshold' => (int) env('POS_LOW_TILL', 1000),

    // Largest single credit allocation a supervisor can grant to a teller.
    'max_top_up' => (int) env('POS_MAX_TOP_UP', 100000),

    // When true, a teller can only sign in from an approved workstation whose
    // device fingerprint matches. Turn this on for real LAN deployments.
    'strict_device_binding' => filter_var(env('POS_STRICT_DEVICE_BINDING', true), FILTER_VALIDATE_BOOL),

    'session_timeout_minutes' => (int) env('POS_SESSION_TIMEOUT', 480),

    // SQLite is a single-file database: tills writing tickets at the same time
    // can meet a locked file or a half-written slip. off, warn or block.
    //   block (default) refuses a second till sign-in while one is live
    //   warn            lets every till sign in and shows a banner instead
    //   off             no guardrail at all
    // MySQL/MariaDB venues are never guarded.
    'sqlite_guard' => env('POS_SQLITE_GUARD', 'block'),

    // How often the POS must poll to be considered active. Kept for backwards
    // compatibility and diagnostics; the SQLite guardrail's liveness window is
    // the session lifetime (SESSION_LIFETIME), so an idle-but-signed-in teller
    // still counts and a closed browser drops out once its session expires.
    'till_heartbeat_minutes' => (int) env('POS_TILL_HEARTBEAT', 5),
];
