<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\EntryTest;
use App\Models\Event;
use App\Models\Faq;
use App\Models\FlashcardDeck;
use App\Models\LibraryItem;
use App\Models\Mock;
use App\Models\Subject;
use App\Models\Topic;
use App\Services\MockBuilder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Sample library items, flashcards, FAQs, mocks and one sample event. All original text. */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->library();
        $this->flashcards();
        $this->faqs();
        $this->mocksAndEvent();

        Announcement::query()->firstOrCreate(['title' => 'Welcome to Raynuc Learning'], [
            'body' => 'The question bank is growing every week. Seed questions are marked as sample content while our team reviews and expands them.',
            'level' => 'info',
        ]);
    }

    private function topic(string $subject, string $topic): ?Topic
    {
        return Topic::query()->where('slug', Str::slug(Str::slug($subject).' '.$topic))->first();
    }

    private function library(): void
    {
        $items = [
            ['formula_sheet', 'Kinematics formula sheet', 'Physics', 'Kinematics', 'free', <<<'MD'
## Equations of motion (constant acceleration)
| Quantity | Formula |
|---|---|
| Final velocity | $v = u + at$ |
| Displacement | $s = ut + \tfrac{1}{2}at^2$ |
| Without time | $v^2 = u^2 + 2as$ |
| Average velocity | $\bar v = \tfrac{u + v}{2}$ |

## Projectiles (launch speed $u$, angle $\theta$, $g = 9.8\ \text{m/s}^2$)
- Time of flight: $T = \dfrac{2u\sin\theta}{g}$
- Maximum height: $H = \dfrac{u^2\sin^2\theta}{2g}$
- Range: $R = \dfrac{u^2\sin 2\theta}{g}$ (largest at $45^\circ$)

**Exam tip:** write down $u, v, a, s, t$, tick the three you know, and choose the equation that leaves out the one you don't need.
MD],
            ['note', 'Mole concept in 10 minutes', 'Chemistry', 'Stoichiometry & Mole Concept', 'free', <<<'MD'
## What a mole is
One mole is $6.02 \times 10^{23}$ particles (Avogadro's number, $N_A$).

## The three conversions you need
1. **Mass ↔ moles:** $n = \dfrac{m}{M}$ (M = molar mass in g/mol)
2. **Moles ↔ particles:** $N = nN_A$
3. **Moles ↔ gas volume at STP:** $V = n \times 22.4\ \text{dm}^3$

## Solving a stoichiometry question
1. Balance the equation.
2. Convert what you are given into moles.
3. Use the mole ratio from the balanced equation.
4. Convert back to the unit asked for.

**Common trap:** using the mass ratio instead of the mole ratio.
MD],
            ['formula_sheet', 'Differentiation rules', 'Mathematics', 'Differentiation', 'free', <<<'MD'
| Function | Derivative |
|---|---|
| $x^n$ | $nx^{n-1}$ |
| $e^x$ | $e^x$ |
| $\ln x$ | $\dfrac{1}{x}$ |
| $\sin x$ | $\cos x$ |
| $\cos x$ | $-\sin x$ |
| $\tan x$ | $\sec^2 x$ |

- **Product rule:** $(uv)' = u'v + uv'$
- **Quotient rule:** $\left(\dfrac{u}{v}\right)' = \dfrac{u'v - uv'}{v^2}$
- **Chain rule:** $\dfrac{d}{dx}f(g(x)) = f'(g(x))\,g'(x)$
MD],
            ['note', 'English tenses at a glance', 'English', 'Tenses', 'free', <<<'MD'
| Tense | Form | Example |
|---|---|---|
| Present simple | V1 / V1+s | She **studies** daily. |
| Present continuous | is/am/are + V-ing | She **is studying** now. |
| Present perfect | has/have + V3 | She **has finished** the mock. |
| Past simple | V2 | She **solved** it yesterday. |
| Past perfect | had + V3 | She **had left** before the test began. |
| Future simple | will + V1 | She **will appear** in the NET. |

**Signal words:** *since/for* → perfect tenses; *yesterday/ago* → past simple; *now/at the moment* → continuous.
MD],
            ['note', 'Electrostatics: concepts that repeat in entry tests', 'Physics', 'Electrostatics', 'pro', <<<'MD'
## Coulomb's law
$F = k\dfrac{q_1q_2}{r^2}$ with $k = 9 \times 10^9\ \text{N m}^2\text{C}^{-2}$. Doubling the distance makes the force one quarter.

## Electric field and potential
- Field of a point charge: $E = k\dfrac{q}{r^2}$ (vector, points away from +q)
- Potential: $V = k\dfrac{q}{r}$ (scalar)
- Inside a charged conductor: $E = 0$ and $V$ is constant.

## Capacitors
- $C = \dfrac{Q}{V}$, parallel plates: $C = \dfrac{\varepsilon_0 A}{d}$
- Series: $\dfrac{1}{C} = \sum \dfrac{1}{C_i}$; parallel: $C = \sum C_i$
- Energy stored: $U = \tfrac{1}{2}CV^2$
MD],
            ['note', 'Cell organelles and their jobs', 'Biology', 'Cell Biology', 'pro', <<<'MD'
| Organelle | Main job |
|---|---|
| Nucleus | Holds DNA; controls the cell |
| Mitochondrion | Aerobic respiration (ATP) |
| Ribosome | Protein synthesis |
| Rough ER | Makes and transports proteins |
| Smooth ER | Lipid synthesis, detoxification |
| Golgi apparatus | Modifies and packages proteins |
| Lysosome | Digestion with hydrolytic enzymes |
| Chloroplast | Photosynthesis (plants) |

**Remember:** prokaryotes have ribosomes (70S) but no membrane-bound organelles.
MD],
        ];

        foreach ($items as [$type, $title, $subject, $topic, $access, $body]) {
            $t = $this->topic($subject, $topic);
            LibraryItem::query()->updateOrCreate(['slug' => Str::slug($title)], [
                'type' => $type,
                'title' => $title,
                'description' => Str::limit(strip_tags(preg_replace('/[#|*$]/', '', $body)), 140),
                'body' => $body,
                'subject_id' => Subject::query()->where('name', $subject)->value('id'),
                'topic_id' => $t?->id,
                'access' => $access,
                'is_sample' => true,
            ]);
        }
    }

    private function flashcards(): void
    {
        $vocab = [
            ['Abundant', 'Existing in large quantities; plentiful.', 'Water is abundant in the northern valleys.'],
            ['Candid', 'Truthful and straightforward; frank.', 'Her candid feedback helped him improve.'],
            ['Diligent', 'Showing care and steady effort in work.', 'Diligent students revise a little every day.'],
            ['Eloquent', 'Fluent and persuasive in speaking or writing.', 'He gave an eloquent speech at the ceremony.'],
            ['Frugal', 'Careful with money or resources; not wasteful.', 'A frugal budget left money for books.'],
            ['Gregarious', 'Fond of company; sociable.', 'Gregarious people enjoy group study.'],
            ['Hinder', 'To make something difficult; obstruct.', 'Noise can hinder concentration.'],
            ['Impartial', 'Treating all sides equally; fair.', 'The judge must stay impartial.'],
            ['Jubilant', 'Feeling or expressing great joy.', 'The jubilant team celebrated their win.'],
            ['Lucid', 'Clear and easy to understand.', 'The teacher gave a lucid explanation.'],
            ['Meticulous', 'Showing great attention to detail.', 'Meticulous notes make revision easier.'],
            ['Novice', 'A person new to an activity; beginner.', 'A novice coder starts with simple programs.'],
            ['Obsolete', 'No longer in use; out of date.', 'Floppy disks are now obsolete.'],
            ['Pragmatic', 'Dealing with things in a practical way.', 'A pragmatic plan focuses on weak topics first.'],
            ['Resilient', 'Able to recover quickly from difficulty.', 'Resilient students bounce back after a bad mock.'],
            ['Scrutinize', 'To examine closely and carefully.', 'Scrutinize each option before answering.'],
            ['Tenacious', 'Holding firmly to a goal; persistent.', 'Her tenacious effort paid off on result day.'],
            ['Ubiquitous', 'Present or found everywhere.', 'Smartphones have become ubiquitous.'],
            ['Verbose', 'Using more words than needed.', 'Avoid verbose answers in timed tests.'],
            ['Zeal', 'Great energy or enthusiasm for a cause.', 'He studied with zeal before the exam.'],
        ];
        $deck = FlashcardDeck::query()->updateOrCreate(['slug' => 'essential-vocabulary-1'], [
            'title' => 'Essential vocabulary 1', 'description' => 'Common words for English sections of entry tests (sample deck).',
            'subject_id' => Subject::query()->where('name', 'English')->value('id'), 'access' => 'free', 'is_sample' => true,
        ]);
        $deck->cards()->delete();
        foreach ($vocab as $i => [$front, $back, $example]) {
            $deck->cards()->create(['front' => $front, 'back' => $back, 'example' => $example, 'sort_order' => $i]);
        }

        $constants = [
            ['Speed of light, c', '3.0 × 10⁸ m/s', null],
            ['Gravitational constant, G', '6.67 × 10⁻¹¹ N m² kg⁻²', null],
            ['Charge of an electron, e', '1.6 × 10⁻¹⁹ C', null],
            ['Mass of an electron', '9.11 × 10⁻³¹ kg', null],
            ["Planck's constant, h", '6.63 × 10⁻³⁴ J s', null],
            ["Avogadro's number, N_A", '6.02 × 10²³ mol⁻¹', null],
            ['Coulomb constant, k', '9.0 × 10⁹ N m² C⁻²', null],
            ['1 electronvolt', '1.6 × 10⁻¹⁹ J', null],
            ['Molar volume of gas at STP', '22.4 dm³ mol⁻¹', null],
            ['Acceleration due to gravity, g', '9.8 m/s² (often 10 m/s² in MCQs)', null],
        ];
        $deck = FlashcardDeck::query()->updateOrCreate(['slug' => 'physical-constants'], [
            'title' => 'Physical constants', 'description' => 'Constants you should know by heart (sample deck).',
            'subject_id' => Subject::query()->where('name', 'Physics')->value('id'), 'access' => 'pro', 'is_sample' => true,
        ]);
        $deck->cards()->delete();
        foreach ($constants as $i => [$front, $back, $example]) {
            $deck->cards()->create(['front' => $front, 'back' => $back, 'example' => $example, 'sort_order' => $i]);
        }
    }

    private function faqs(): void
    {
        $faqs = [
            ['general', 'What is Raynuc Learning?', 'An online prep platform for Pakistani university entry tests. You practise MCQs by subject and topic, take adaptive tests that focus on your weak topics, and sit timed mocks that follow each test\'s pattern.'],
            ['general', 'Which entry tests are covered?', 'NUST NET, FAST, NED, GIKI, UET ECAT, IBA, LUMS, PIEAS, COMSATS, Air University and MDCAT. Each test page shows the pattern we use and where it comes from; always confirm with the university\'s latest notice.'],
            ['practice', 'How do adaptive tests work?', 'We track your accuracy, recent results and speed for every topic. Each adaptive test picks more questions from topics where you are weakest, and adjusts difficulty as you improve.'],
            ['practice', 'Are the questions copied from past papers?', 'No. Our questions are written for Raynuc Learning. Past papers in the library are labelled as such and are only included where we are allowed to share them.'],
            ['ai', 'What is Raynuc AI?', 'Raynuc is an AI study partner that explains questions step by step. It runs on open-weight models. During a live mock or event it will not reveal answers; explanations open after you submit.'],
            ['billing', 'How much does Pro cost?', 'Pro is Rs 399 per month. The current price and limits are always shown on the pricing page.'],
            ['billing', 'How do I pay?', 'Send the amount by JazzCash, Easypaisa or bank transfer to the account shown on the billing page, then upload your receipt and transaction ID. Pro is activated after our team verifies the payment.'],
            ['billing', 'Can I get a refund?', 'If your payment cannot be verified it is rejected with a reason and no plan is activated. For any other issue, contact us from the Contact page.'],
            ['events', 'What are Prepathon and Mockathon?', 'Scheduled online events: everyone takes the same timed paper in the same window, and a live leaderboard ranks participants by score and time.'],
        ];
        foreach ($faqs as $i => [$cat, $q, $a]) {
            Faq::query()->updateOrCreate(['question' => $q], ['answer' => $a, 'category' => $cat, 'sort_order' => $i]);
        }
    }

    private function mocksAndEvent(): void
    {
        $builder = app(MockBuilder::class);
        foreach (EntryTest::query()->get() as $test) {
            $mock = Mock::query()->updateOrCreate(['slug' => $test->slug.'-full-mock-1'], [
                'entry_test_id' => $test->id,
                'title' => $test->short_name.' Full Mock 1',
                'description' => 'Full-length timed mock following the '.$test->short_name.' pattern (sample paper built from the current question bank).',
                'duration_minutes' => $test->duration_minutes,
                'is_pro' => false,
            ]);
            $builder->build($mock);
            $mini = Mock::query()->updateOrCreate(['slug' => $test->slug.'-mini-mock'], [
                'entry_test_id' => $test->id,
                'title' => $test->short_name.' Mini Mock (25%)',
                'description' => 'A quarter-length mock with the same section balance, for a quick timed check.',
                'duration_minutes' => max(15, (int) round($test->duration_minutes / 4)),
                'is_pro' => true,
            ]);
            $builder->build($mini, 0.25);
        }

        $nust = EntryTest::query()->where('slug', 'nust-net')->first() ?? EntryTest::query()->first();
        $paper = Mock::query()->updateOrCreate(['slug' => 'mockathon-sample-paper'], [
            'entry_test_id' => $nust->id,
            'title' => 'Mockathon sample paper',
            'description' => 'Paper used by the sample Mockathon event.',
            'duration_minutes' => 45,
            'is_published' => false, // only reachable through the event
        ]);
        $builder->build($paper, 0.2);

        $start = now()->addWeek()->startOfDay()->setTime(18, 0);
        Event::query()->updateOrCreate(['slug' => 'sample-mockathon'], [
            'type' => 'mockathon',
            'title' => 'Sample Mockathon (NUST NET style)',
            'description' => 'A sample event created by the seeder to demonstrate registration, the live window and the leaderboard.',
            'entry_test_id' => $nust->id,
            'mock_id' => $paper->id,
            'registration_opens_at' => now(),
            'registration_closes_at' => $start->copy()->addMinutes(30),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(3),
            'duration_minutes' => 45,
        ]);
    }
}
