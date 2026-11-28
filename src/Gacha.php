<?php
declare(strict_types=1);

namespace Ishi720\BysensorGacha;

use InvalidArgumentException;

/**
 * 物欲センサーガチャ
 *
 * 新しい種類を手に入れるたびに、持っていない景品の出やすさを (1 - 減少率) 倍していく。
 * - 持っている景品の出やすさ : 1
 * - 持っていない景品の出やすさ : (1 - 減少率) ^ 持っている種類数
 * 全部の景品の出やすさを足して、その中での割合が確率になる。
 */
final class Gacha
{
    /**
     * @param array<int, array{id:string, name:string}> $prizes 景品の一覧
     * @param float $decay 減少率（30% なら 0.3）。0 以上 1 未満
     */
    public function __construct(
        private array $prizes,
        private float $decay = 0.3,
    ) {
        if ($decay < 0 || $decay >= 1) {
            throw new InvalidArgumentException('decay must be in [0, 1)');
        }
    }

    /**
     * コンプまでの平均回数を指定して作る
     *
     * @param array<int, array{id:string, name:string}> $prizes 景品の一覧
     * @param float $target コンプまでの平均回数
     */
    public static function withTarget(array $prizes, float $target): self
    {
        return new self($prizes, self::decayForTarget(count($prizes), $target));
    }

    /**
     * 何も持っていない状態を返す
     *
     * @return array{owned: array<string, int>, pulls: int}
     */
    public function emptyState(): array
    {
        $owned = [];
        foreach ($this->prizes as $p) {
            $owned[$p['id']] = 0;
        }
        return ['owned' => $owned, 'pulls' => 0];
    }

    /**
     * 景品ごとの出やすさ（重み）を返す
     *
     * @param array $state 所持状態（owned: 景品ID => 所持数）
     * @return array<string, float> 景品ID => 出やすさ
     */
    public function weights(array $state): array
    {
        // 持っている種類数
        $kinds = $this->kinds($state);

        // 持っていない景品の出やすさ
        // 減少率30%なら、1種類ごとに 0.7 倍していく（0.7 を種類数ぶん掛ける）
        $unownedWeight = (1 - $this->decay) ** $kinds;

        $w = [];
        foreach ($this->prizes as $p) {
            // 持っている景品は 1 のまま、持っていない景品は下げた出やすさ
            $w[$p['id']] = ($state['owned'][$p['id']] ?? 0) > 0 ? 1.0 : $unownedWeight;
        }
        return $w;
    }

    /**
     * 景品ごとの確率を返す（合計 1）
     *
     * @param array $state 所持状態
     * @return array<string, float> 景品ID => 確率（0〜1）
     */
    public function rates(array $state): array
    {
        $w = $this->weights($state);
        $total = array_sum($w);
        return array_map(fn(float $x) => $x / $total, $w);
    }

    /**
     * 次の1回で、まだ持っていない景品が出る確率を返す
     *
     * @param array $state 所持状態
     * @return float 確率（0〜1）
     */
    public function newChance(array $state): float
    {
        $sum = 0.0;
        foreach ($this->rates($state) as $id => $r) {
            if (($state['owned'][$id] ?? 0) === 0) {
                $sum += $r;
            }
        }
        return $sum;
    }

    /**
     * ガチャを $count 回引く
     *
     * 出やすさは1回引くたびに計算し直す。
     *
     * @param array $state 所持状態（引いた結果で更新される）
     * @param int   $count 引く回数
     * @return array<int, array{id:string, name:string, is_new:bool}> 引いた結果
     */
    public function draw(array &$state, int $count = 1): array
    {
        $results = [];
        for ($n = 0; $n < $count; $n++) {
            $id = $this->pick($this->weights($state));
            $isNew = $state['owned'][$id] === 0;
            $state['owned'][$id]++;
            $state['pulls']++;
            $results[] = ['id' => $id, 'name' => $this->name($id), 'is_new' => $isNew];
        }
        return $results;
    }

    /**
     * 持っている種類数を返す
     *
     * @param array $state 所持状態
     */
    public function kinds(array $state): int
    {
        return count(array_filter($state['owned'], fn(int $c) => $c > 0));
    }

    /**
     * 全種類そろったかどうか
     *
     * @param array $state 所持状態
     */
    public function isComplete(array $state): bool
    {
        return $this->kinds($state) === count($this->prizes);
    }

    /**
     * 減少率を返す
     */
    public function decay(): float
    {
        return $this->decay;
    }

    /**
     * コンプまでの平均回数を計算する
     *
     * @param int   $n     景品の種類数
     * @param float $decay 減少率（30% なら 0.3）
     * @return float コンプまでの平均回数
     */
    public static function expectedPulls(int $n, float $decay): float
    {
        $sum = 0.0;

        // 持っている種類が 0 の状態から、1種類ずつ順に計算する
        for ($kinds = 0; $kinds < $n; $kinds++) {
            // 持っている景品の出やすさ（1種類につき 1）
            $owned = $kinds;
            // 持っていない景品の出やすさ（種類数 × 下げた出やすさ）
            $unowned = ($n - $kinds) * (1 - $decay) ** $kinds;

            // 新しい景品が出る確率
            $chance = $unowned / ($owned + $unowned);

            // 次の新しい景品が出るまでの平均回数を足していく
            $sum += 1 / $chance;
        }
        return $sum;
    }

    /**
     * コンプまでの平均回数が $target 回になる減少率を探す
     *
     * @param int   $n      景品の種類数
     * @param float $target 目標の平均回数
     * @return float 減少率
     */
    public static function decayForTarget(int $n, float $target): float
    {
        // 減少率0%（普通のガチャ）より少ない回数にはできない
        $min = self::expectedPulls($n, 0.0);
        if ($target < $min) {
            throw new InvalidArgumentException(sprintf('target must be at least %.1f', $min));
        }

        // 減少率の候補を 0% 〜 ほぼ100% の範囲で探す
        $lo = 0.0;
        $hi = 1 - 1e-12;
        for ($i = 0; $i < 100; $i++) {
            // 範囲の真ん中を試す
            $mid = ($lo + $hi) / 2;

            if (self::expectedPulls($n, $mid) < $target) {
                // 平均回数が目標より少ない → 減少率をもっと上げる
                $lo = $mid;
            } else {
                // 平均回数が目標より多い → 減少率を下げる
                $hi = $mid;
            }
        }
        return ($lo + $hi) / 2;
    }

    /**
     * 出やすさの割合に応じて、景品を1つ選ぶ
     *
     * @param array<string, float> $weights 景品ID => 出やすさ
     * @return string 当たった景品ID
     */
    private function pick(array $weights): string
    {
        // 全部の景品の出やすさの合計
        $total = array_sum($weights);

        // 0 〜 合計 の間で、ランダムな位置を決める
        $r = random_int(0, PHP_INT_MAX - 1) / PHP_INT_MAX * $total;

        // 出やすさを順番に引いていき、ランダムな位置に届いた景品が当たり
        foreach ($weights as $id => $w) {
            $r -= $w;
            if ($r < 0) {
                return (string)$id;
            }
        }
        return (string)array_key_last($weights);
    }

    /**
     * 景品IDから名前を返す
     */
    private function name(string $id): string
    {
        foreach ($this->prizes as $p) {
            if ($p['id'] === $id) {
                return $p['name'];
            }
        }
        return $id;
    }
}
