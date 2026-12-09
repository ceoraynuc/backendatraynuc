<?php

namespace Database\Seeders\Generators;

/**
 * Generates ORIGINAL numerical MCQs from templates with computed answers and
 * worked explanations (deterministic: same seed -> same questions).
 *
 * Convention inside templates: "§" marks a LaTeX delimiter and is converted
 * to "$" on output; PHP values are always interpolated as {$var}.
 *
 * Each item: subject, topic, difficulty, stem, options[4], answer (index), explanation, tags.
 */
class ParametricQuestions
{
    private array $items = [];

    private array $stems = [];

    public function generate(int $seed = 2026): array
    {
        mt_srand($seed);
        $this->maths();
        $this->physics();
        $this->chemistry();
        $this->iq();
        $this->computer();

        return $this->items;
    }

    // ------------------------------------------------------------------ helpers

    private function add(string $subject, string $topic, string $difficulty, string $stem, $answer, array $distractors, string $explanation, array $tags = []): void
    {
        $tex = fn (string $s) => str_replace('§', '$', $s);
        $stem = $tex($stem);
        if (isset($this->stems[$stem])) {
            return;
        }
        $answer = $tex((string) $answer);
        $opts = [];
        foreach ($distractors as $d) {
            $d = $tex((string) $d);
            if ($d !== $answer && ! in_array($d, $opts, true)) {
                $opts[] = $d;
            }
            if (count($opts) === 3) {
                break;
            }
        }
        if (count($opts) < 3) {
            return; // not enough distinct distractors; skip rather than emit a weak item
        }
        $pos = mt_rand(0, 3);
        array_splice($opts, $pos, 0, [$answer]);
        $this->stems[$stem] = true;
        $this->items[] = [
            'subject' => $subject, 'topic' => $topic, 'difficulty' => $difficulty, 'stem' => $stem,
            'options' => $opts, 'answer' => $pos, 'explanation' => $tex($explanation), 'tags' => array_merge(['numerical'], $tags),
        ];
    }

    private static function f(float|int $x, int $dp = 2): string
    {
        $s = number_format((float) $x, $dp, '.', '');

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function pick(array $a): mixed
    {
        return $a[mt_rand(0, count($a) - 1)];
    }

    private static function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : self::gcd($b, $a % $b);
    }

    private static function signed(int $v, string $suffix): string
    {
        return ($v >= 0 ? '+ ' : '- ').abs($v).$suffix;
    }

    // ------------------------------------------------------------------ maths

    private function maths(): void
    {
        $S = 'Mathematics';
        $fact = fn ($n) => array_product(range(1, max(1, $n)));

        // Quadratics: sum / product of roots
        for ($i = 0; $i < 18; $i++) {
            $r1 = mt_rand(-6, 9);
            $r2 = mt_rand(-6, 9);
            $b = -($r1 + $r2);
            $c = $r1 * $r2;
            if ($b === 0 || $c === 0) {
                continue;
            }
            $sum = $r1 + $r2;
            $eq = '§x^2 '.self::signed($b, 'x').' '.self::signed($c, '').' = 0§';
            if ($i % 2 === 0) {
                $this->add($S, 'Algebra & Quadratics', 'easy', "What is the sum of the roots of {$eq}?", $sum,
                    [-$sum, $c, $sum + 1, $sum - 2],
                    "For §x^2 + bx + c = 0§ the sum of the roots is §-b§. Here §b = {$b}§, so the sum is {$sum}.", ['quadratic', 'roots']);
            } else {
                $this->add($S, 'Algebra & Quadratics', 'easy', "What is the product of the roots of {$eq}?", $c,
                    [-$c, $sum, $c + 2, $c - 1],
                    "For §x^2 + bx + c = 0§ the product of the roots is §c§, so it equals {$c}. (The roots are {$r1} and {$r2}.)", ['quadratic', 'roots']);
            }
        }

        // Arithmetic progression nth term
        for ($i = 0; $i < 10; $i++) {
            $a = mt_rand(-5, 12);
            $d = self::pick([-4, -3, -2, 2, 3, 4, 5, 6, 7]);
            $n = mt_rand(8, 30);
            $t = $a + ($n - 1) * $d;
            $seq = implode(', ', [$a, $a + $d, $a + 2 * $d, $a + 3 * $d]);
            $nm1 = $n - 1;
            $this->add($S, 'Sequences & Series', 'easy', "What is the {$n}th term of the arithmetic sequence {$seq}, ...?", $t,
                [$a + $n * $d, $a + ($n - 2) * $d, $n * $d, $t + 1],
                "§a_n = a + (n-1)d§ with §a = {$a}§ and §d = {$d}§: §a_{{$n}} = {$a} + {$nm1} \\times ({$d}) = {$t}§.", ['AP']);
        }

        // AP sum
        for ($i = 0; $i < 6; $i++) {
            $a = mt_rand(1, 9);
            $d = mt_rand(2, 6);
            $n = mt_rand(10, 25);
            $sum = intdiv($n * (2 * $a + ($n - 1) * $d), 2);
            $a2 = $a + $d;
            $a3 = $a + 2 * $d;
            $twoA = 2 * $a;
            $nd = ($n - 1) * $d;
            $this->add($S, 'Sequences & Series', 'medium', "Find the sum of the first {$n} terms of the arithmetic series {$a} + {$a2} + {$a3} + ...", $sum,
                [$sum + $n, $n * ($a + ($n - 1) * $d), $sum - $d * $n, intdiv($n * (2 * $a + $n * $d), 2)],
                "§S_n = \\frac{n}{2}[2a + (n-1)d] = \\frac{{$n}}{2}[{$twoA} + {$nd}] = {$sum}§.", ['AP', 'sum']);
        }

        // GP sum
        for ($i = 0; $i < 6; $i++) {
            $a = mt_rand(1, 5);
            $r = self::pick([2, 3]);
            $n = mt_rand(4, 7);
            $sum = intdiv($a * ($r ** $n - 1), $r - 1);
            $a2 = $a * $r;
            $a3 = $a * $r * $r;
            $this->add($S, 'Sequences & Series', 'medium', "What is the sum of the first {$n} terms of the geometric series {$a} + {$a2} + {$a3} + ...?", $sum,
                [$a * $r ** $n, $sum + $a * $r ** $n, $sum - $a, intdiv($a * ($r ** ($n - 1) - 1), $r - 1)],
                "§S_n = a\\frac{r^n - 1}{r - 1} = {$a} \\cdot \\frac{{$r}^{{$n}} - 1}{{$r} - 1} = {$sum}§.", ['GP', 'sum']);
        }

        // Logarithms
        $logs = [[2, 5], [2, 7], [3, 4], [5, 3], [10, 4], [4, 3], [6, 2], [7, 2], [2, 10], [3, 5]];
        foreach ($logs as $k => [$b, $e]) {
            $v = $b ** $e;
            if ($k % 2 === 0) {
                $this->add($S, 'Logarithms & Exponents', 'easy', "Evaluate §\\log_{{$b}} {$v}§.", $e,
                    [$e + 1, $e - 1, intdiv($v, $b), $b * $e],
                    "{$v} = §{$b}^{{$e}}§, so §\\log_{{$b}} {$v} = {$e}§.", ['logarithm']);
            } else {
                $this->add($S, 'Logarithms & Exponents', 'medium', "If §\\log_a {$v} = {$e}§, what is §a§?", $b,
                    [$b + 1, $e, $b * 2, $b + 3],
                    "§\\log_a {$v} = {$e}§ means §a^{{$e}} = {$v}§, so §a = {$b}§.", ['logarithm']);
            }
        }

        // Combinations / permutations
        for ($i = 0; $i < 12; $i++) {
            $n = mt_rand(5, 10);
            $r = mt_rand(2, 4);
            $nr = $n - $r;
            $C = intdiv($fact($n), $fact($r) * $fact($nr));
            $P = intdiv($fact($n), $fact($nr));
            if ($i % 2 === 0) {
                $this->add($S, 'Permutations, Combinations & Probability', 'medium',
                    "In how many ways can a committee of {$r} be chosen from {$n} students?", $C,
                    [$P, $C + $n, $n * $r, $C * 2],
                    "Order does not matter, so use §^{{$n}}C_{{$r}} = \\frac{{$n}!}{{$r}!\\,{$nr}!} = {$C}§.", ['combinations']);
            } else {
                $this->add($S, 'Permutations, Combinations & Probability', 'medium',
                    "In how many ways can {$r} different prizes be given to {$r} of {$n} students (one prize each)?", $P,
                    [$C, $P + $n, $P * 2, $P - $n],
                    "Order matters because the prizes differ, so use §^{{$n}}P_{{$r}} = \\frac{{$n}!}{{$nr}!} = {$P}§.", ['permutations']);
            }
        }

        // Two dice probability
        $ways = [2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 7 => 6, 8 => 5, 9 => 4, 10 => 3, 11 => 2, 12 => 1];
        foreach ([3, 5, 6, 7, 9, 11] as $s) {
            $w = $ways[$s];
            $g = self::gcd($w, 36);
            $ans = ($w / $g).'/'.(36 / $g);
            $this->add($S, 'Permutations, Combinations & Probability', 'medium',
                "Two fair dice are thrown. What is the probability that the sum is {$s}?", $ans,
                ["{$w}/6", ($w + 1).'/36', '1/'.$s, '1/12', '1/9', '1/6', '1/4'],
                "There are 36 equally likely outcomes and {$w} of them give a sum of {$s}, so the probability is {$w}/36 = {$ans}.", ['probability', 'dice']);
        }

        // Coordinate geometry: distance
        foreach ([[3, 4, 5], [6, 8, 10], [5, 12, 13], [8, 15, 17], [9, 12, 15], [7, 24, 25]] as [$p, $q, $h]) {
            $x1 = mt_rand(-5, 5);
            $y1 = mt_rand(-5, 5);
            $x2 = $x1 + $p * self::pick([1, -1]);
            $y2 = $y1 + $q * self::pick([1, -1]);
            $dx = $x2 - $x1;
            $dy = $y2 - $y1;
            $sq = $p * $p + $q * $q;
            $this->add($S, 'Coordinate Geometry', 'easy', "Find the distance between the points ({$x1}, {$y1}) and ({$x2}, {$y2}).", $h,
                [$p + $q, $h + 1, $sq, $h + 3],
                "§d = \\sqrt{({$dx})^2 + ({$dy})^2} = \\sqrt{{$sq}} = {$h}§.", ['distance formula']);
        }
        // Slope
        for ($i = 0; $i < 6; $i++) {
            $x1 = mt_rand(-6, 6);
            $y1 = mt_rand(-6, 6);
            $dx = self::pick([1, 2, 3, 4]);
            $m = self::pick([-3, -2, 2, 3, 4]);
            $x2 = $x1 + $dx;
            $y2 = $y1 + $m * $dx;
            $dy = $y2 - $y1;
            $this->add($S, 'Coordinate Geometry', 'easy', "What is the slope of the line through ({$x1}, {$y1}) and ({$x2}, {$y2})?", $m,
                [-$m, $dx, '1/'.$m, $m + 1],
                "§m = \\frac{y_2 - y_1}{x_2 - x_1} = \\frac{{$dy}}{{$dx}} = {$m}§.", ['slope']);
        }

        // Differentiation
        for ($i = 0; $i < 10; $i++) {
            $a = mt_rand(2, 6);
            $n = mt_rand(2, 4);
            $b = mt_rand(1, 9);
            $k = mt_rand(1, 3);
            $an = $a * $n;
            $n1 = $n - 1;
            $kp = $k ** $n1;
            $ans = $an * $kp + $b;
            $this->add($S, 'Differentiation', $n > 2 ? 'medium' : 'easy',
                "If §f(x) = {$a}x^{{$n}} + {$b}x§, what is §f'({$k})§?", $ans,
                [$a * $k ** $n + $b * $k, $an * $kp, $an * $k ** $n + $b, $ans + $a],
                "§f'(x) = {$an}x^{{$n1}} + {$b}§, so §f'({$k}) = {$an} \\times {$kp} + {$b} = {$ans}§.", ['power rule']);
        }

        // Definite integrals
        for ($i = 0; $i < 8; $i++) {
            $n = mt_rand(1, 3);
            $k = mt_rand(1, 3);
            $n1 = $n + 1;
            $c = mt_rand(1, 3);
            $a = $n1 * $c;
            $kp = $k ** $n1;
            $ans = $c * $kp;
            $this->add($S, 'Integration', 'medium', "Evaluate §\\int_0^{{$k}} {$a}x^{{$n}}\\,dx§.", $ans,
                [$a * $k ** $n, $a * $kp, $ans + $a, $ans * 2],
                "§\\int {$a}x^{{$n}}\\,dx = \\frac{{$a}}{{$n1}}x^{{$n1}} = {$c}x^{{$n1}}§. At §x = {$k}§ this is §{$c} \\times {$kp} = {$ans}§, and at 0 it is 0.", ['definite integral']);
        }

        // Determinants
        for ($i = 0; $i < 8; $i++) {
            [$p, $q, $r, $s] = [mt_rand(-5, 9), mt_rand(-5, 9), mt_rand(-5, 9), mt_rand(-5, 9)];
            $det = $p * $s - $q * $r;
            $this->add($S, 'Matrices & Determinants', 'easy',
                "Find the determinant of the matrix §\\begin{pmatrix} {$p} & {$q} \\\\ {$r} & {$s} \\end{pmatrix}§.", $det,
                [$p * $s + $q * $r, $q * $r - $p * $s, $p * $q - $r * $s, $det + 1, $det - 2],
                "§|A| = ad - bc = ({$p})({$s}) - ({$q})({$r}) = {$det}§.", ['determinant']);
        }

        // Complex modulus
        foreach ([[3, 4, 5], [5, 12, 13], [6, 8, 10], [8, 15, 17], [12, 5, 13], [4, 3, 5]] as [$x, $y, $h]) {
            $sx = self::pick([1, -1]) * $x;
            $sy = self::pick([1, -1]) * $y;
            $z = $sx.($sy >= 0 ? ' + ' : ' - ').abs($sy).'i';
            $x2 = $x * $x;
            $y2 = $y * $y;
            $this->add($S, 'Complex Numbers', 'easy', "What is the modulus of §z = {$z}§?", $h,
                [$x + $y, $h * $h, abs($sx + $sy) === $h ? $h + 4 : abs($sx + $sy), $h + 2],
                "§|z| = \\sqrt{a^2 + b^2} = \\sqrt{{$x2} + {$y2}} = {$h}§.", ['modulus']);
        }
    }

    // ------------------------------------------------------------------ physics

    private function physics(): void
    {
        $S = 'Physics';
        for ($i = 0; $i < 8; $i++) {
            $u = mt_rand(0, 12);
            $a = mt_rand(2, 6);
            $t = mt_rand(3, 10);
            $v = $u + $a * $t;
            $this->add($S, 'Kinematics', 'easy',
                "A body moving at {$u} m/s accelerates uniformly at {$a} m/s² for {$t} s. What is its final velocity?", "{$v} m/s",
                [($a * $t + 1).' m/s', ($u + $a).' m/s', ($v + $a).' m/s', ($u * $t + $a).' m/s'],
                "§v = u + at = {$u} + ({$a})({$t}) = {$v}§ m/s.", ['equations of motion']);
        }
        for ($i = 0; $i < 8; $i++) {
            $u = mt_rand(0, 10);
            $a = 2 * mt_rand(1, 3);
            $t = mt_rand(2, 8);
            $s = $u * $t + intdiv($a * $t * $t, 2);
            $this->add($S, 'Kinematics', 'medium',
                "A car with initial speed {$u} m/s accelerates at {$a} m/s² for {$t} s. How far does it travel in this time?", "{$s} m",
                [($u * $t + $a * $t * $t).' m', ($s + $u + 1).' m', ($u * $t + $a * $t).' m', ($s * 2).' m'],
                "§s = ut + \\tfrac{1}{2}at^2 = ({$u})({$t}) + \\tfrac{1}{2}({$a})({$t})^2 = {$s}§ m.", ['equations of motion']);
        }
        for ($i = 0; $i < 6; $i++) {
            $m = mt_rand(2, 25);
            $a = mt_rand(2, 9);
            $F = $m * $a;
            $this->add($S, "Newton's Laws & Dynamics", 'easy', "What net force is needed to give a {$m} kg mass an acceleration of {$a} m/s²?", "{$F} N",
                [($m + $a).' N', self::f($m / $a).' N', ($F * 10).' N', ($F + $m).' N'],
                "Newton's second law: §F = ma = ({$m})({$a}) = {$F}§ N.", ['F = ma']);
        }
        for ($i = 0; $i < 5; $i++) {
            $m = mt_rand(2, 12);
            $v1 = mt_rand(2, 10);
            $dv = mt_rand(2, 8);
            $v2 = $v1 + $dv;
            $dp = $m * $dv;
            $this->add($S, "Newton's Laws & Dynamics", 'medium',
                "A {$m} kg ball's speed increases from {$v1} m/s to {$v2} m/s along a straight line. What is the change in its momentum?", "{$dp} kg·m/s",
                [($m * $v2).' kg·m/s', ($m * ($v1 + $v2)).' kg·m/s', $dv.' kg·m/s', ($dp + $m).' kg·m/s'],
                "§\\Delta p = m(v_2 - v_1) = {$m} \\times {$dv} = {$dp}§ kg·m/s.", ['momentum']);
        }
        for ($i = 0; $i < 6; $i++) {
            $m = 2 * mt_rand(1, 10);
            $v = mt_rand(2, 12);
            $ke = intdiv($m * $v * $v, 2);
            $this->add($S, 'Work, Energy & Power', 'easy', "Find the kinetic energy of a {$m} kg object moving at {$v} m/s.", "{$ke} J",
                [($m * $v * $v).' J', ($m * $v).' J', intdiv($m * $v, 2).' J', ($ke + $m).' J'],
                "§K = \\tfrac{1}{2}mv^2 = \\tfrac{1}{2}({$m})({$v})^2 = {$ke}§ J.", ['kinetic energy']);
        }
        for ($i = 0; $i < 6; $i++) {
            $m = mt_rand(2, 30);
            $h = mt_rand(2, 25);
            $pe = $m * 10 * $h;
            $this->add($S, 'Work, Energy & Power', 'easy', "A {$m} kg box is lifted {$h} m vertically. Taking g = 10 m/s², what is the gain in its gravitational potential energy?", "{$pe} J",
                [($m * $h).' J', self::f($pe / 2).' J', ($m * 10 + $h).' J', ($pe * 10).' J'],
                "§U = mgh = ({$m})(10)({$h}) = {$pe}§ J.", ['potential energy']);
        }
        for ($i = 0; $i < 5; $i++) {
            $t = mt_rand(2, 10);
            $P = 10 * mt_rand(3, 30);
            $W = $P * $t;
            $this->add($S, 'Work, Energy & Power', 'easy', "A motor does {$W} J of work in {$t} s. What is its average power?", "{$P} W",
                [($W * $t).' W', self::f($P / 2).' W', ($P + $t).' W', ($P * 10).' W'],
                "§P = W/t = {$W}/{$t} = {$P}§ W.", ['power']);
        }
        for ($i = 0; $i < 6; $i++) {
            $I = self::pick([0.5, 1, 1.5, 2, 2.5, 3, 4]);
            $R = mt_rand(2, 24);
            $V = self::f($I * $R);
            $this->add($S, 'Current Electricity', 'easy', "A current of {$I} A flows through a {$R} Ω resistor. What is the potential difference across it?", "{$V} V",
                [self::f($R / $I).' V', self::f($I / $R, 3).' V', self::f($I * $R + $R).' V', self::f($I * $R * 2).' V'],
                "Ohm's law: §V = IR = ({$I})({$R}) = {$V}§ V.", ["Ohm's law"]);
        }
        foreach ([[2, 3, 6], [3, 6, 12], [4, 4, 2], [6, 12, 4], [10, 15, 30], [4, 12, 6]] as $k => [$r1, $r2, $x]) {
            if ($k % 2 === 0) {
                $par = self::f($r1 * $r2 / ($r1 + $r2));
                $prod = $r1 * $r2;
                $tot = $r1 + $r2;
                $this->add($S, 'Current Electricity', 'medium', "Resistors of {$r1} Ω and {$r2} Ω are connected in parallel. What is their equivalent resistance?", "{$par} Ω",
                    [$tot.' Ω', self::f($tot / 2 + 0.5).' Ω', self::f($r1 * $r2 / ($r1 + $r2) + 1).' Ω', $prod.' Ω'],
                    "§\\frac{1}{R} = \\frac{1}{{$r1}} + \\frac{1}{{$r2}}§, so §R = \\frac{{$r1} \\times {$r2}}{{$r1} + {$r2}} = \\frac{{$prod}}{{$tot}} = {$par}§ Ω.", ['parallel']);
            } else {
                $sum = $r1 + $r2 + $x;
                $this->add($S, 'Current Electricity', 'easy', "Three resistors of {$r1} Ω, {$r2} Ω and {$x} Ω are connected in series. What is the total resistance?", "{$sum} Ω",
                    [self::f(1 / (1 / $r1 + 1 / $r2 + 1 / $x)).' Ω', ($sum - $x).' Ω', ($r1 * $r2 * $x).' Ω', ($sum + 2).' Ω'],
                    "In series the resistances add: §R = {$r1} + {$r2} + {$x} = {$sum}§ Ω.", ['series']);
            }
        }
        for ($i = 0; $i < 5; $i++) {
            $V = self::pick([6, 12, 24, 120, 220, 230]);
            $I = self::pick([0.5, 1, 2, 3, 5]);
            $P = self::f($V * $I);
            $this->add($S, 'Current Electricity', 'easy', "An appliance draws {$I} A from a {$V} V supply. What power does it use?", "{$P} W",
                [self::f($V / $I).' W', self::f($V * $I / 2).' W', self::f($V + $I).' W', self::f($I * $I * $V + 1).' W'],
                "§P = VI = ({$V})({$I}) = {$P}§ W.", ['electric power']);
        }
        for ($i = 0; $i < 6; $i++) {
            $f = self::pick([50, 100, 200, 250, 400, 500, 680]);
            $lambda = self::pick([0.5, 0.8, 1.2, 1.5, 2, 2.5]);
            $v = self::f($f * $lambda);
            $this->add($S, 'Oscillations & Waves', 'easy', "A wave has frequency {$f} Hz and wavelength {$lambda} m. What is its speed?", "{$v} m/s",
                [self::f($f / $lambda).' m/s', self::f($lambda / $f, 4).' m/s', self::f($f * $lambda * 2).' m/s', self::f($f + $lambda).' m/s'],
                "§v = f\\lambda = ({$f})({$lambda}) = {$v}§ m/s.", ['wave equation']);
        }
        for ($i = 0; $i < 5; $i++) {
            $v = self::pick([4, 6, 8, 10, 12, 20]);
            $r = self::pick([2, 4, 5, 8, 10]);
            $ac = self::f($v * $v / $r);
            $this->add($S, 'Circular Motion & Gravitation', 'medium', "An object moves in a circle of radius {$r} m at a constant speed of {$v} m/s. What is its centripetal acceleration?", "{$ac} m/s²",
                [self::f($v / $r).' m/s²', self::f($v * $r).' m/s²', self::f($v * $v / $r * 2).' m/s²', self::f($v * $v * $r).' m/s²'],
                "§a_c = \\frac{v^2}{r} = \\frac{{$v}^2}{{$r}} = {$ac}§ m/s².", ['centripetal']);
        }
    }

    // ------------------------------------------------------------------ chemistry

    private function chemistry(): void
    {
        $S = 'Chemistry';
        $molar = ['H₂O' => 18, 'CO₂' => 44, 'CH₄' => 16, 'NH₃' => 17, 'O₂' => 32, 'NaOH' => 40, 'CaCO₃' => 100, 'HCl' => 36.5];
        $k = 0;
        foreach ($molar as $formula => $M) {
            $n = self::pick([0.25, 0.5, 1.5, 2, 2.5, 3, 4]);
            $m = self::f($n * $M);
            $ns = self::f($n);
            $this->add($S, 'Stoichiometry & Mole Concept', 'easy', "How many moles are present in {$m} g of {$formula}? (Molar mass = {$M} g/mol)", "{$ns} mol",
                [self::f($n * $M * $M).' mol', self::f($n * 2).' mol', self::f($M / ($n * $M) + 0.1, 3).' mol', self::f($n + 1).' mol'],
                "§n = \\frac{m}{M} = \\frac{{$m}}{{$M}} = {$ns}§ mol.", ['moles']);
            if ($k++ < 5) {
                $N = self::f($n * 6.02, 3);
                $this->add($S, 'Stoichiometry & Mole Concept', 'medium', "How many molecules are in {$ns} mol of {$formula}? (§N_A = 6.02 \\times 10^{23}§)", "{$N} × 10²³",
                    [self::f(6.02 / $n, 3).' × 10²³', self::f($n * 6.02 * $M, 3).' × 10²³', self::f($n * 6.02 + 1, 3).' × 10²³', '6.02 × 10²³'],
                    "Number of molecules §= nN_A = {$ns} \\times 6.02 \\times 10^{23} = {$N} \\times 10^{23}§.", ['Avogadro']);
            }
        }
        foreach ([0.5, 1, 1.5, 2, 3, 0.25] as $n) {
            $V = self::f($n * 22.4);
            $ns = self::f($n);
            $this->add($S, 'Gases & States of Matter', 'easy', "What volume does {$ns} mol of an ideal gas occupy at STP (molar volume 22.4 dm³)?", "{$V} dm³",
                [self::f(22.4 / $n).' dm³', self::f($n * 44.8).' dm³', self::f($n * 24).' dm³', self::f($n * 22.4 + 11.2).' dm³'],
                "§V = n \\times 22.4 = {$ns} \\times 22.4 = {$V}§ dm³.", ['molar volume']);
        }
        $sup = ['1' => '¹', '2' => '²', '3' => '³', '4' => '⁴', '5' => '⁵'];
        foreach ([1, 2, 3, 4, 5] as $p) {
            $pb = 14 - $p;
            $this->add($S, 'Acids, Bases & Salts', 'easy', "What is the pH of a 1 × 10⁻{$sup[$p]} M solution of HCl (a strong acid) at 25 °C?", $p,
                [$pb, $p + 1, -$p, 7], "HCl ionises completely, so §[H^+] = 10^{-{$p}}§ M and §pH = -\\log[H^+] = {$p}§.", ['pH']);
            $this->add($S, 'Acids, Bases & Salts', 'medium', "What is the pH of a 1 × 10⁻{$sup[$p]} M solution of NaOH (a strong base) at 25 °C?", $pb,
                [$p, 14 + $p, $pb - 1, $pb + 1],
                "§[OH^-] = 10^{-{$p}}§ M, so §pOH = {$p}§ and §pH = 14 - pOH = {$pb}§.", ['pH', 'pOH']);
        }
        for ($i = 0; $i < 6; $i++) {
            $M1 = self::pick([0.5, 1, 2, 3, 6]);
            $V1 = self::pick([50, 100, 150, 200, 250]);
            $V2 = $V1 * self::pick([2, 4, 5]);
            $M2 = self::f($M1 * $V1 / $V2, 3);
            $this->add($S, 'Stoichiometry & Mole Concept', 'medium', "{$V1} cm³ of {$M1} M NaCl is diluted with water to {$V2} cm³. What is the new concentration?", "{$M2} M",
                [self::f($M1 * $V2 / $V1, 3).' M', self::f($M1 * $V1 / $V2 * 2, 3).' M', self::f($M1 * $V1 / $V2 * 10, 3).' M', self::f($M1, 3).' M'],
                "§M_1V_1 = M_2V_2 \\Rightarrow M_2 = \\frac{({$M1})({$V1})}{{$V2}} = {$M2}§ M.", ['dilution', 'molarity']);
        }
    }

    // ------------------------------------------------------------------ IQ

    private function iq(): void
    {
        $S = 'IQ / Analytical';
        for ($i = 0; $i < 8; $i++) {
            $a = mt_rand(2, 30);
            $d = self::pick([3, 4, 5, 6, 7, 9, 11, -3, -4]);
            $seq = [$a, $a + $d, $a + 2 * $d, $a + 3 * $d, $a + 4 * $d];
            $next = $a + 5 * $d;
            $last = $seq[4];
            $this->add($S, 'Number Series', 'easy', 'Find the next number: '.implode(', ', $seq).', ?', $next,
                [$next + 1, $next - $d - 1, $next + $d, $next - 2], "Each term changes by {$d}: {$last} + ({$d}) = {$next}.", ['series']);
        }
        for ($i = 0; $i < 6; $i++) {
            $a = mt_rand(1, 5);
            $r = self::pick([2, 3]);
            $seq = [$a, $a * $r, $a * $r ** 2, $a * $r ** 3];
            $next = $a * $r ** 4;
            $last = $seq[3];
            $this->add($S, 'Number Series', 'easy', 'Find the next number: '.implode(', ', $seq).', ?', $next,
                [$next - $a, $last + $r, $next + $r, $last * ($r + 1)], "Each term is multiplied by {$r}: {$last} × {$r} = {$next}.", ['series']);
        }
        for ($i = 0; $i < 5; $i++) {
            $s = mt_rand(2, 6) + $i;
            $add = $i % 2;
            $seq = array_map(fn ($k) => $k * $k + $add, range($s, $s + 3));
            $n = $s + 4;
            $next = $n * $n + $add;
            $rule = $add ? 'n² + 1' : 'n²';
            $s1 = $s + 1;
            $this->add($S, 'Number Series', 'medium', 'Find the next number: '.implode(', ', $seq).', ?', $next,
                [$next + 1, $next - 2, $seq[3] + ($seq[3] - $seq[2]), $next + $n], "The terms follow {$rule} for n = {$s}, {$s1}, … so the next term is {$next}.", ['series', 'squares']);
        }
        $enc = fn (string $w, int $k) => implode('', array_map(fn ($c) => chr((ord($c) - 65 + $k + 26) % 26 + 65), str_split($w)));
        foreach ([['CAT', 'DOG'], ['PEN', 'INK'], ['SUN', 'MAP'], ['BOOK', 'DESK'], ['LAMP', 'FISH'], ['ROAD', 'TREE'], ['GOLD', 'SILK'], ['WIND', 'RAIN']] as [$w1, $w2]) {
            $k = self::pick([1, 2, 3, -1, -2]);
            $c1 = $enc($w1, $k);
            $c2 = $enc($w2, $k);
            $dir = $k > 0 ? 'forward' : 'backward';
            $abs = abs($k);
            $this->add($S, 'Coding-Decoding', 'medium', "In a certain code, {$w1} is written as {$c1}. How is {$w2} written in that code?", $c2,
                [$enc($w2, -$k), $enc($w2, $k + 1), strrev($c2), $enc($w2, $k * 2)],
                "Each letter is shifted {$abs} place(s) {$dir} in the alphabet, so {$w2} becomes {$c2}.", ['letter shift']);
        }
        foreach ([[3, 4, 5], [6, 8, 10], [5, 12, 13], [9, 12, 15], [8, 6, 10], [12, 16, 20]] as [$p, $q, $h]) {
            $d1 = self::pick(['north', 'south']);
            $d2 = self::pick(['east', 'west']);
            $this->add($S, 'Directions & Distance', 'medium', "Ali walks {$p} km {$d1}, then turns and walks {$q} km {$d2}. How far is he from his starting point?", "{$h} km",
                [($p + $q).' km', (abs($q - $p) ?: 1).' km', ($h + 1).' km', ($h * 2).' km'],
                "The two legs are at right angles, so the distance is §\\sqrt{{$p}^2 + {$q}^2} = {$h}§ km.", ['Pythagoras']);
        }
    }

    // ------------------------------------------------------------------ computer

    private function computer(): void
    {
        $S = 'Computer Basics';
        $used = [];
        $fresh = function (int $lo, int $hi) use (&$used) {
            do {
                $n = mt_rand($lo, $hi);
            } while (isset($used[$n]));
            $used[$n] = true;

            return $n;
        };
        for ($i = 0; $i < 9; $i++) {
            $n = $fresh(9, 120);
            $b = decbin($n);
            $this->add($S, 'Number Systems', 'easy', "What is the binary representation of the decimal number {$n}?", $b,
                [decbin($n + 1), decbin($n - 1), decbin($n * 2), decbin($n + 2)],
                "Divide {$n} by 2 repeatedly and read the remainders from bottom to top: {$n} = {$b}₂.", ['binary']);
        }
        for ($i = 0; $i < 9; $i++) {
            $n = $fresh(9, 200);
            $b = decbin($n);
            $this->add($S, 'Number Systems', 'easy', "Convert the binary number {$b}₂ to decimal.", $n,
                [$n + 1, $n - 2, $n * 2, $n + 4],
                "Add the place values of the 1-bits: {$b}₂ = {$n}.", ['binary']);
        }
        for ($i = 0; $i < 6; $i++) {
            $n = $fresh(26, 255);
            $h = strtoupper(dechex($n));
            $parts = [];
            foreach (str_split($h) as $idx => $digit) {
                $parts[] = hexdec($digit).' × 16^'.(strlen($h) - 1 - $idx);
            }
            $this->add($S, 'Number Systems', 'medium', "What is the decimal value of the hexadecimal number {$h}₁₆?", $n,
                [$n + 16, $n - 1, $n + 10, $n + 6],
                'Each hex digit is weighted by a power of 16: '.implode(' + ', $parts)." = {$n}.", ['hexadecimal']);
        }
    }
}
