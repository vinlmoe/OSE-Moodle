<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_ose\local\calc;

/**
 * Nombre décimal exact, pour que les sommes et les comparaisons de seuil ne passent jamais par
 * des flottants binaires.
 *
 * Un nombre est un entier signé de 10^-20 (vingt décimales). Additions et soustractions sont
 * exactes ; produits et quotients sont tronqués à la vingtième décimale, vers zéro. BCMath est
 * utilisé s'il est disponible ; sinon une arithmétique sur des entiers en tranches de sept
 * chiffres fait exactement les mêmes opérations et donne le même résultat, chiffre pour chiffre.
 *
 * L'arrondi au dix-millième se fait une seule fois, sur le résultat (round()), et l'affichage
 * passe par format().
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class decimal {
    /** Nombre de décimales gardées pendant un calcul. */
    const SCALE = 20;

    /** Décimales des valeurs enregistrées (DECIMAL(12,4)). */
    const STORED = 4;

    /** Base des tranches de l'arithmétique sans BCMath. */
    private const BASE = 10000000;

    /** Chiffres par tranche. */
    private const DIGITS = 7;

    /** @var bool|null Vrai pour forcer (ou interdire) BCMath ; nul pour le choisir s'il existe. */
    public static $usebcmath = null;

    /** @var bool Signe : vrai si négatif. */
    private $negative;

    /** @var string Valeur absolue, en entier de 10^-SCALE, sans zéro de tête. */
    private $magnitude;

    /**
     * Constructeur.
     *
     * @param bool $negative Négatif.
     * @param string $magnitude Valeur absolue en unités de 10^-SCALE.
     */
    private function __construct(bool $negative, string $magnitude) {
        $magnitude = ltrim($magnitude, '0');
        $this->magnitude = $magnitude === '' ? '0' : $magnitude;
        $this->negative = $negative && $this->magnitude !== '0';
    }

    /**
     * Lit un nombre : entier, flottant, booléen ou texte (virgule ou point décimal).
     *
     * @param mixed $value Valeur.
     * @return self|null Nul si la valeur n'est pas un nombre.
     */
    public static function of($value): ?self {
        if ($value instanceof self) {
            return $value;
        }
        if (is_bool($value)) {
            return self::parse($value ? '1' : '0');
        }
        if (is_int($value)) {
            return self::parse((string) $value);
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                return null;
            }
            // L'écriture la plus courte qui redonne le même flottant : 0.1 et non 0.1000000000000000055.
            $text = json_encode($value);
            if (stripos($text, 'e') !== false) {
                $text = sprintf('%.' . self::SCALE . 'F', $value);
            }
            return self::parse($text);
        }
        if (is_string($value)) {
            return self::parse(str_replace(',', '.', trim($value)));
        }
        return null;
    }

    /**
     * Lit une écriture décimale.
     *
     * @param string $text Texte : signe facultatif, chiffres, point facultatif.
     * @return self|null
     */
    private static function parse(string $text): ?self {
        if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $text, $match) || ($match[2] === '' && ($match[3] ?? '') === '')) {
            return null;
        }
        $fraction = substr(str_pad($match[3] ?? '', self::SCALE, '0'), 0, self::SCALE);
        return new self($match[1] === '-', $match[2] . $fraction);
    }

    /**
     * Zéro.
     *
     * @return self
     */
    public static function zero(): self {
        return new self(false, '0');
    }

    /**
     * BCMath est-il employé ?
     *
     * @return bool
     */
    private static function bc(): bool {
        if (self::$usebcmath === null) {
            return function_exists('bcadd');
        }
        return self::$usebcmath && function_exists('bcadd');
    }

    /**
     * Écriture complète, à SCALE décimales, pour BCMath.
     *
     * @return string
     */
    private function full(): string {
        $digits = str_pad($this->magnitude, self::SCALE + 1, '0', STR_PAD_LEFT);
        return ($this->negative ? '-' : '') . substr($digits, 0, -self::SCALE) . '.' . substr($digits, -self::SCALE);
    }

    /**
     * Somme.
     *
     * @param self $other Autre terme.
     * @return self
     */
    public function add(self $other): self {
        if (self::bc()) {
            return self::parse(bcadd($this->full(), $other->full(), self::SCALE));
        }
        if ($this->negative === $other->negative) {
            return new self($this->negative, self::big_add($this->magnitude, $other->magnitude));
        }
        $cmp = self::big_cmp($this->magnitude, $other->magnitude);
        if ($cmp === 0) {
            return self::zero();
        }
        return $cmp > 0
            ? new self($this->negative, self::big_sub($this->magnitude, $other->magnitude))
            : new self($other->negative, self::big_sub($other->magnitude, $this->magnitude));
    }

    /**
     * Différence.
     *
     * @param self $other Terme retranché.
     * @return self
     */
    public function sub(self $other): self {
        return $this->add($other->neg());
    }

    /**
     * Produit, tronqué à SCALE décimales.
     *
     * @param self $other Facteur.
     * @return self
     */
    public function mul(self $other): self {
        if (self::bc()) {
            return self::parse(bcmul($this->full(), $other->full(), self::SCALE));
        }
        $product = self::big_mul($this->magnitude, $other->magnitude);
        $product = strlen($product) > self::SCALE ? substr($product, 0, -self::SCALE) : '0';
        return new self($this->negative !== $other->negative, $product);
    }

    /**
     * Quotient, tronqué à SCALE décimales.
     *
     * @param self $other Diviseur, non nul.
     * @return self
     */
    public function div(self $other): self {
        if ($other->is_zero()) {
            throw new \DivisionByZeroError('Division by zero');
        }
        if (self::bc()) {
            return self::parse(bcdiv($this->full(), $other->full(), self::SCALE));
        }
        $quotient = self::big_div($this->magnitude . str_repeat('0', self::SCALE), $other->magnitude);
        return new self($this->negative !== $other->negative, $quotient);
    }

    /**
     * Opposé.
     *
     * @return self
     */
    public function neg(): self {
        return new self(!$this->negative, $this->magnitude);
    }

    /**
     * Valeur absolue.
     *
     * @return self
     */
    public function abs(): self {
        return new self(false, $this->magnitude);
    }

    /**
     * Comparaison.
     *
     * @param self $other Autre nombre.
     * @return int -1, 0 ou 1.
     */
    public function cmp(self $other): int {
        if ($this->negative !== $other->negative) {
            return $this->negative ? -1 : 1;
        }
        $cmp = self::big_cmp($this->magnitude, $other->magnitude);
        return $this->negative ? -$cmp : $cmp;
    }

    /**
     * Le nombre est-il nul ?
     *
     * @return bool
     */
    public function is_zero(): bool {
        return $this->magnitude === '0';
    }

    /**
     * Arrondi à un nombre de décimales, la moitié s'éloignant de zéro (comme un tableur).
     *
     * @param int $places Décimales, de 0 à SCALE.
     * @return self
     */
    public function round(int $places = self::STORED): self {
        $places = max(0, min(self::SCALE, $places));
        $drop = self::SCALE - $places;
        if ($drop === 0) {
            return $this;
        }
        $digits = str_pad($this->magnitude, $drop + 1, '0', STR_PAD_LEFT);
        $kept = substr($digits, 0, -$drop);
        $first = (int) substr($digits, -$drop, 1);
        if ($first >= 5) {
            $kept = self::big_add($kept, '1');
        }
        return new self($this->negative, $kept . str_repeat('0', $drop));
    }

    /**
     * Écriture décimale, sans zéros inutiles.
     *
     * @param int|null $places Décimales fixes après arrondi, ou nul pour l'écriture exacte réduite.
     * @return string Point décimal.
     */
    public function to_string(?int $places = null): string {
        $value = $places === null ? $this : $this->round($places);
        $digits = str_pad($value->magnitude, self::SCALE + 1, '0', STR_PAD_LEFT);
        $integer = substr($digits, 0, -self::SCALE);
        $fraction = substr($digits, -self::SCALE);
        $fraction = $places === null ? rtrim($fraction, '0') : substr($fraction, 0, $places);
        return ($value->negative ? '-' : '') . $integer . ($fraction !== '' ? '.' . $fraction : '');
    }

    /**
     * Valeur enregistrable : arrondie au dix-millième.
     *
     * @return string
     */
    public function stored(): string {
        return $this->to_string(self::STORED);
    }

    /**
     * Flottant le plus proche de la valeur arrondie au dix-millième.
     *
     * @return float
     */
    public function to_float(): float {
        return (float) $this->stored();
    }

    /**
     * Affichage d'un nombre, dans la langue de l'utilisateur. C'est l'unique fonction d'arrondi
     * pour l'affichage.
     *
     * @param mixed $value Nombre, texte numérique ou nul.
     * @param int $places Décimales au plus ; les zéros de fin sont retirés.
     * @return string Vide si la valeur n'est pas un nombre.
     */
    public static function format($value, int $places = 2): string {
        $number = self::of($value);
        if ($number === null) {
            return '';
        }
        $text = $number->to_string($places);
        if (strpos($text, '.') !== false) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        if ($text === '-0') {
            $text = '0';
        }
        $separator = function_exists('get_string') ? get_string('decsep', 'langconfig') : '.';
        return str_replace('.', $separator, $text);
    }

    /**
     * Tranches de sept chiffres, de la moins significative à la plus significative.
     *
     * @param string $digits Entier positif.
     * @return int[]
     */
    private static function limbs(string $digits): array {
        $limbs = [];
        for ($end = strlen($digits); $end > 0; $end -= self::DIGITS) {
            $start = max(0, $end - self::DIGITS);
            $limbs[] = (int) substr($digits, $start, $end - $start);
        }
        return $limbs ?: [0];
    }

    /**
     * Entier écrit à partir de ses tranches.
     *
     * @param int[] $limbs Tranches.
     * @return string
     */
    private static function unlimbs(array $limbs): string {
        while (count($limbs) > 1 && end($limbs) === 0) {
            array_pop($limbs);
        }
        $text = (string) array_pop($limbs);
        while ($limbs) {
            $text .= str_pad((string) array_pop($limbs), self::DIGITS, '0', STR_PAD_LEFT);
        }
        return $text;
    }

    /**
     * Compare deux entiers positifs.
     *
     * @param string $a Entier.
     * @param string $b Entier.
     * @return int
     */
    private static function big_cmp(string $a, string $b): int {
        $a = ltrim($a, '0');
        $b = ltrim($b, '0');
        if (strlen($a) !== strlen($b)) {
            return strlen($a) <=> strlen($b);
        }
        return strcmp($a, $b) <=> 0;
    }

    /**
     * Somme de deux entiers positifs.
     *
     * @param string $a Entier.
     * @param string $b Entier.
     * @return string
     */
    private static function big_add(string $a, string $b): string {
        $x = self::limbs($a);
        $y = self::limbs($b);
        $result = [];
        $carry = 0;
        for ($i = 0, $n = max(count($x), count($y)); $i < $n; $i++) {
            $sum = ($x[$i] ?? 0) + ($y[$i] ?? 0) + $carry;
            $carry = intdiv($sum, self::BASE);
            $result[] = $sum % self::BASE;
        }
        if ($carry) {
            $result[] = $carry;
        }
        return self::unlimbs($result);
    }

    /**
     * Différence de deux entiers positifs, le premier au moins égal au second.
     *
     * @param string $a Entier.
     * @param string $b Entier.
     * @return string
     */
    private static function big_sub(string $a, string $b): string {
        $x = self::limbs($a);
        $y = self::limbs($b);
        $result = [];
        $borrow = 0;
        foreach ($x as $i => $limb) {
            $diff = $limb - ($y[$i] ?? 0) - $borrow;
            $borrow = $diff < 0 ? 1 : 0;
            $result[] = $diff + $borrow * self::BASE;
        }
        return self::unlimbs($result);
    }

    /**
     * Produit de deux entiers positifs.
     *
     * @param string $a Entier.
     * @param string $b Entier.
     * @return string
     */
    private static function big_mul(string $a, string $b): string {
        $x = self::limbs($a);
        $y = self::limbs($b);
        $result = array_fill(0, count($x) + count($y) + 1, 0);
        foreach ($x as $i => $xi) {
            if ($xi === 0) {
                continue;
            }
            $carry = 0;
            foreach ($y as $j => $yj) {
                $current = $result[$i + $j] + $xi * $yj + $carry;
                $carry = intdiv($current, self::BASE);
                $result[$i + $j] = $current % self::BASE;
            }
            $k = $i + count($y);
            while ($carry) {
                $current = $result[$k] + $carry;
                $carry = intdiv($current, self::BASE);
                $result[$k] = $current % self::BASE;
                $k++;
            }
        }
        return self::unlimbs($result);
    }

    /**
     * Quotient entier de deux entiers positifs, tronqué.
     *
     * @param string $a Dividende.
     * @param string $b Diviseur, non nul.
     * @return string
     */
    private static function big_div(string $a, string $b): string {
        $b = ltrim($b, '0');
        $quotient = '';
        $remainder = '0';
        $length = strlen($a);
        for ($i = 0; $i < $length; $i++) {
            $remainder = ltrim($remainder . $a[$i], '0');
            $remainder = $remainder === '' ? '0' : $remainder;
            $digit = 0;
            while (self::big_cmp($remainder, $b) >= 0) {
                $remainder = self::big_sub($remainder, $b);
                $digit++;
            }
            $quotient .= $digit;
        }
        return $quotient;
    }
}
