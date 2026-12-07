<?php

namespace Tests\Feature;

use App\Exceptions\BettingException;
use App\Models\Bet;
use App\Models\Event;
use App\Models\Fight;
use App\Models\GameMasterProfile;
use App\Models\ShiftSession;
use App\Models\TellerProfile;
use App\Models\User;
use App\Models\VirtualWallet;
use App\Models\WalletTransaction;
use App\Services\BettingService;
use App\Services\WalletService;
use App\Support\HouseAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Money conservation under a random shift: bets placed, pulled back, graded,
 * regraded, drawn and cancelled in any order. Whatever the pit does, the credits
 * a fight takes in must be the credits it pays back out, and a wallet may only
 * move by a stake, a payout, a refund or a regrade correction.
 *
 * The sequences are seeded, so a failure replays exactly the same run.
 */
class MoneyConservationFuzzTest extends TestCase
{
    use RefreshDatabase;

    private const SEEDS = [20261118, 7, 991, 424242];

    private BettingService $betting;

    private User $gmUser;

    private Event $event;

    /** @var array<int, User> */
    private array $tellers = [];

    private int $fightNo = 0;

    private int $initialTotal = 0;

    private int $placements = 0;

    private int $gradings = 0;

    private int $regrades = 0;

    private int $voids = 0;

    private int $seedRows = 0;

    private int $drawMoneyLost = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->betting = app(BettingService::class);

        $this->gmUser = User::create([
            'name' => 'GM Fuzz',
            'username' => 'gm.fuzz',
            'password' => 'Password@123',
            'role' => User::ROLE_GAME_MASTER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $gm = GameMasterProfile::create(['user_id' => $this->gmUser->id]);

        $this->event = Event::create([
            'code' => 'EVT-FUZZ',
            'name' => 'Fuzz Derby',
            'type' => Event::TYPE_REGULAR,
            'game_master_id' => $gm->id,
            'starts_at' => now(),
            'stop_ratio' => 1.400,
            'draw_ratio' => 7,
            'status' => Event::STATUS_OPEN,
        ]);

        foreach (['POS-FUZZ-1', 'POS-FUZZ-2', 'POS-FUZZ-3'] as $code) {
            $this->tellers[] = $this->teller($code);
        }

        $this->initialTotal = (int) VirtualWallet::sum('balance_credits');
        $this->seedRows = WalletTransaction::where('type', WalletTransaction::TYPE_SEED)->count();
    }

    public function test_random_sequences_never_create_or_destroy_credits(): void
    {
        foreach (self::SEEDS as $seed) {
            $this->runSequence($seed);
        }

        // Guard against a vacuous pass: the run has to have done real work.
        $this->assertGreaterThan(25, $this->placements, 'too few bets landed to trust this run');
        $this->assertGreaterThan(10, $this->gradings, 'too few fights were graded to trust this run');
        $this->assertGreaterThan(0, $this->regrades, 'no regrade was exercised');
        $this->assertGreaterThan(0, $this->voids, 'no bet was voided');
        $this->assertGreaterThan(0, $this->drawMoneyLost, 'no meron/wala call had losing draw tickets in the pot');

        // The random run rarely builds a draw book fat enough to pay less than
        // the card price, so the surplus-refund reversal gets its own turn.
        $this->assertDrawSurplusSurvivesARegrade();
    }

    /**
     * Commission rates in the configured 6%-10% range, one-sided books and draws
     * must all conserve money and never produce a negative payout.
     */
    public function test_commission_rates_and_edge_cases_conserve_money(): void
    {
        foreach ([600, 700, 800, 900, 1000] as $bp) {
            config(['pos.plasada_bp' => $bp]);

            // One-sided book: a single corner holds the whole pool and wins it,
            // so there is no losing stake to fund a cut and commission is zero.
            $fight = $this->openFight();
            $this->betting->placeBet($this->tellers[0], $fight, Fight::SIDE_RED, 1000);
            $this->betting->placeBet($this->tellers[1], $fight, Fight::SIDE_RED, 500);
            $this->betting->lockBetting($fight, $this->gmUser);
            $this->betting->declareResult($fight, Fight::RESULT_MERON, $this->gmUser);
            $fight->refresh();

            $this->assertSame(0, $this->fightNet($fight->id), 'one-sided fight #'.$fight->id.' nets to zero');
            $this->assertSame(0, (int) $fight->commission_credits, 'one-sided book takes no commission at '.$bp.' bp');
            foreach ($fight->bets as $bet) {
                $this->assertGreaterThanOrEqual(0, (int) $bet->potential_payout, 'payout must not be negative');
            }

            // Asymmetric book: a small losing side funds the cut on a large
            // winner, exercising the commission cap path.
            $fight = $this->openFight();
            $this->betting->placeBet($this->tellers[0], $fight, Fight::SIDE_RED, 5000);
            $this->betting->placeBet($this->tellers[1], $fight, Fight::SIDE_BLUE, 500);
            $this->betting->lockBetting($fight, $this->gmUser);
            $this->betting->declareResult($fight, Fight::RESULT_MERON, $this->gmUser);
            $fight->refresh();

            $this->assertSame(0, $this->fightNet($fight->id), 'asymmetric fight #'.$fight->id.' nets to zero');
            $this->assertGreaterThanOrEqual(0, (int) $fight->commission_credits, 'commission must not be negative');
            $this->assertLessThanOrEqual(
                (int) $fight->gross_pool_credits,
                (int) $fight->commission_credits,
                'commission cannot exceed the gross pool'
            );
            foreach ($fight->bets as $bet) {
                $this->assertGreaterThanOrEqual(0, (int) $bet->potential_payout, 'payout must not be negative');
            }

            // Draw: the card price pays the draw from the meron/wala pool and
            // any unused pool is refunded, so the whole book comes back out.
            $fight = $this->openFight();
            $this->betting->placeBet($this->tellers[0], $fight, Fight::SIDE_DRAW, 100);
            $this->betting->placeBet($this->tellers[1], $fight, Fight::SIDE_RED, 1000);
            $this->betting->placeBet($this->tellers[2], $fight, Fight::SIDE_BLUE, 1000);
            $this->betting->lockBetting($fight, $this->gmUser);
            $this->betting->declareResult($fight, Fight::RESULT_DRAW, $this->gmUser);
            $fight->refresh();

            $this->assertSame(0, $this->fightNet($fight->id), 'draw fight #'.$fight->id.' nets to zero');
            foreach ($fight->bets as $bet) {
                $this->assertGreaterThanOrEqual(0, (int) $bet->potential_payout, 'payout must not be negative');
            }

            $this->assertBooksBalance();
        }

        $this->assertSame($this->initialTotal, (int) VirtualWallet::sum('balance_credits'), 'total credits conserved across all rates');
        $this->assertSame(
            (int) Fight::sum('commission_credits'),
            HouseAccount::user()->creditBalance(),
            'house wallet holds exactly the recorded plasada across all rates'
        );
    }

    /**
     * A thin draw book is paid what the pool can fund and the unused pool goes
     * back to the losing side. Regrading that fight must first take that refund
     * back, or the next grading pays the same credits out twice.
     */
    private function assertDrawSurplusSurvivesARegrade(): void
    {
        $fight = $this->openFight();

        $this->betting->placeBet($this->tellers[0], $fight, Fight::SIDE_DRAW, 100);
        $this->betting->placeBet($this->tellers[1], $fight, Fight::SIDE_RED, 1000);
        $this->betting->placeBet($this->tellers[2], $fight, Fight::SIDE_BLUE, 1000);

        $before = $this->fightNet($fight->id);

        $this->betting->lockBetting($fight, $this->gmUser);
        $this->betting->declareResult($fight, Fight::RESULT_DRAW, $this->gmUser);

        $fight->refresh();
        $this->assertSame(Fight::RESULT_DRAW, $fight->result);
        // 2,100 live: the draw ticket is paid what the pool can fund and the
        // unused pool goes back to meron/wala, so the whole book comes back.
        $this->assertSame(2100, $this->fightNet($fight->id) - $before, 'the draw call returns the whole book');

        $surplus = (int) $fight->bets()->where('refunded_credits', '>', 0)->sum('refunded_credits');
        $this->assertGreaterThan(0, $surplus, 'this card should have unused pool to hand back');

        $afterDraw = $this->fightNet($fight->id);

        $this->betting->regrade($fight, Fight::RESULT_MERON, $this->gmUser, 'fuzz regrade');

        // The commission moves from the pool to the house wallet, so the whole
        // fight still settles to zero.
        $this->assertSame(0, $this->fightNet($fight->id), 'regrading the draw settles to its net pool');
        $this->assertSame(Fight::RESULT_MERON, $fight->fresh()->result);

        // The draw ticket lost a meron call, so its 100 must be inside meron's
        // payout rather than stranded in a wallet that nobody can claim.
        $paid = (int) Bet::where('fight_id', $fight->id)->where('status', Bet::STATUS_WON)->sum('potential_payout');
        $this->assertSame(1995, $paid);

        $this->assertFullyBalanced($fight);
    }

    private function runSequence(int $seed): void
    {
        mt_srand($seed);

        for ($cycle = 0; $cycle < 8; $cycle++) {
            $fight = $this->openFight();

            $ops = mt_rand(4, 9);

            for ($i = 0; $i < $ops; $i++) {
                $this->tick();

                if (mt_rand(0, 9) < 7) {
                    $this->randomBet($fight);
                } else {
                    $this->randomVoid($fight);
                }
            }

            $this->tick();
            $this->grade($fight);

            $fight->refresh();

            if ($fight->status === Fight::STATUS_SETTLED && mt_rand(0, 1) === 0) {
                $this->tick();
                $this->regrade($fight);
            }

            $fight->refresh();
            $this->assertTrue($fight->isTerminal(), 'every cycle must leave the fight finalised');
            $this->assertSame(0, $this->fightNet($fight->id), 'fight #'.$fight->id.' settled to its net pool');
            $this->assertBooksBalance();
        }
    }

    private function openFight(): Fight
    {
        $fight = Fight::create([
            'event_id' => $this->event->id,
            'fight_no' => ++$this->fightNo,
            'odds_red' => 1.850,
            'odds_blue' => 2.050,
            'stop_ratio' => 1.400,
            'status' => Fight::STATUS_SCHEDULED,
        ]);

        $this->betting->openBetting($fight, $this->gmUser);

        return $fight;
    }

    private function randomBet(Fight $fight): void
    {
        if ($fight->fresh()->status !== Fight::STATUS_BETTING_OPEN) {
            return;
        }

        $teller = $this->tellers[mt_rand(0, count($this->tellers) - 1)];

        $side = [
            Fight::SIDE_RED,
            Fight::SIDE_RED,
            Fight::SIDE_BLUE,
            Fight::SIDE_BLUE,
            Fight::SIDE_DRAW,
        ][mt_rand(0, 4)];

        $amount = [100, 250, 500, 1000, 2000, 3500][mt_rand(0, 5)];

        try {
            $this->betting->placeBet($teller, $fight, $side, $amount);
            $this->placements++;
        } catch (BettingException $e) {
            // A stopped or locked corner refused the money: that is the pit
            // working, not a money error.
        }
    }

    private function randomVoid(Fight $fight): void
    {
        $bet = $fight->bets()->where('status', Bet::STATUS_ACTIVE)->inRandomOrder()->first();

        if (! $bet) {
            return;
        }

        try {
            $this->betting->voidBet($bet, 'fuzz pull-back', $this->gmUser);
            $this->voids++;
        } catch (BettingException $e) {
            // The fight may have been finalised between the pick and the call.
        }
    }

    private function grade(Fight $fight): void
    {
        $activeStake = (int) $fight->bets()->where('status', Bet::STATUS_ACTIVE)->sum('amount_credits');
        $drawStake = (int) $fight->bets()->where('status', Bet::STATUS_ACTIVE)->where('side', Fight::SIDE_DRAW)->sum('amount_credits');
        $before = $this->fightNet($fight->id);
        $graded = false;

        try {
            switch (mt_rand(0, 4)) {
                case 0:
                case 1:
                case 2:
                    if ($fight->fresh()->status === Fight::STATUS_BETTING_OPEN) {
                        $this->betting->lockBetting($fight, $this->gmUser);
                    }

                    $pick = mt_rand(0, 2);
                    $result = [Fight::RESULT_MERON, Fight::RESULT_WALA, Fight::RESULT_DRAW][$pick];

                    $this->betting->declareResult($fight, $result, $this->gmUser);

                    if ($drawStake > 0 && $result !== Fight::RESULT_DRAW) {
                        $this->drawMoneyLost++;
                    }

                    $graded = true;
                    break;
                case 3:
                    $this->betting->cancelFight($fight, 'fuzz cancel', $this->gmUser);
                    $graded = true;
                    break;
                default:
                    $this->betting->voidFight($fight, 'fuzz void', $this->gmUser);
                    $graded = true;
            }
        } catch (BettingException $e) {
            // Grading refused; the fallback below still has to balance.
        }

        $fight->refresh();

        if (! $graded || ! $fight->isTerminal()) {
            $activeStake = (int) $fight->bets()->where('status', Bet::STATUS_ACTIVE)->sum('amount_credits');
            $before = $this->fightNet($fight->id);

            $this->betting->cancelFight($fight, 'fuzz fallback', $this->gmUser);
            $fight->refresh();
        }

        $this->gradings++;

        // The whole pool that was live at grading has to come back out: the
        // winning side's net payout, the house's commission and any refunds all
        // land in wallets, so the fight itself still takes in and pays back 0.
        $returned = $this->fightNet($fight->id) - $before;

        $this->assertSame(
            $activeStake,
            $returned,
            'settling fight #'.$fight->id.' must return the whole live stake: payouts, refunds and the house cut all land in wallets'
        );
    }

    private function regrade(Fight $fight): void
    {
        $before = $this->fightNet($fight->id);
        $surplus = (int) $fight->bets()->where('refunded_credits', '>', 0)->sum('refunded_credits');

        $options = array_values(array_diff(
            [Fight::RESULT_MERON, Fight::RESULT_WALA, Fight::RESULT_DRAW, Fight::RESULT_CANCELLED],
            [$fight->result]
        ));

        try {
            $this->betting->regrade($fight, $options[mt_rand(0, count($options) - 1)], $this->gmUser, 'fuzz regrade');
        } catch (BettingException $e) {
            return;
        }

        $this->regrades++;

        // A regrade moves credits between wallets, including the house wallet
        // and its reversed commission; the fight still nets to zero.
        $this->assertSame(0, $this->fightNet($fight->id), 'fight #'.$fight->id.' still balances after regrading');
    }

    private function assertFullyBalanced(Fight $fight): void
    {
        $this->assertSame(0, $this->fightNet($fight->id), 'the regraded fight settled to its net pool');
        $this->assertBooksBalance();
    }

    private function assertBooksBalance(): void
    {
        $allowed = [
            WalletTransaction::TYPE_SEED,
            WalletTransaction::TYPE_BET_HOLD,
            WalletTransaction::TYPE_PAYOUT,
            WalletTransaction::TYPE_VOID_REFUND,
            WalletTransaction::TYPE_ADJUSTMENT,
            WalletTransaction::TYPE_COMMISSION,
        ];

        $types = WalletTransaction::distinct()->pluck('type')->all();

        $this->assertSame([], array_values(array_diff($types, $allowed)), 'wallets may only move by stakes, payouts, refunds and regrade corrections');
        $this->assertSame($this->seedRows, WalletTransaction::where('type', WalletTransaction::TYPE_SEED)->count(), 'no credits were minted after the opening seed');

        $this->assertSame(
            0,
            WalletTransaction::whereIn('type', [WalletTransaction::TYPE_PAYOUT, WalletTransaction::TYPE_VOID_REFUND])
                ->where(fn ($q) => $q->whereNull('bet_id')->orWhereNull('fight_id'))
                ->count(),
            'every payout and refund must name the ticket and the fight it settles'
        );

        $issues = app(WalletService::class)->verify();

        $this->assertSame([], $issues['issues'], 'a wallet balance drifted from its ledger');
        $this->assertSame($this->initialTotal, (int) VirtualWallet::sum('balance_credits'), 'the house cut must stay inside the wallets');
        $this->assertSame(
            (int) Fight::sum('commission_credits'),
            HouseAccount::user()->creditBalance(),
            'the house wallet must hold exactly the plasada recorded on the fights'
        );
    }

    private function fightNet(int $fightId): int
    {
        return (int) WalletTransaction::where('fight_id', $fightId)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount_credits ELSE -amount_credits END), 0) AS net")
            ->value('net');
    }

    private function tick(): void
    {
        // Move the clock so the duplicate-slip guard cannot swallow a bet and the
        // report dates stay sane; 11s is past its 5s window.
        $this->travel(11)->seconds();
    }

    private function teller(string $code): User
    {
        $user = User::create([
            'name' => 'Teller '.$code,
            'username' => strtolower($code),
            'password' => 'Password@123',
            'role' => User::ROLE_TELLER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $teller = TellerProfile::create([
            'user_id' => $user->id,
            'teller_code' => $code,
            'game_master_id' => $this->event->game_master_id,
            'status' => 'active',
        ]);

        $user->walletOrCreate();
        app(WalletService::class)->seedCredits($user, 50000, null, 'fuzz allocation');

        ShiftSession::create([
            'teller_id' => $teller->id,
            'opened_at' => now(),
            'status' => ShiftSession::STATUS_OPEN,
        ]);

        return $user;
    }
}
