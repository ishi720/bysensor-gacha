<?php
declare(strict_types=1);

namespace Ishi720\BysensorGacha\Tests;

use InvalidArgumentException;
use Ishi720\BysensorGacha\Gacha;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GachaTest extends TestCase
{
    /**
     * 景品10種類（p0 〜 p9）
     *
     * @return array<int, array{id:string, name:string}>
     */
    private static function prizes(): array
    {
        $prizes = [];
        for ($i = 0; $i < 10; $i++) {
            $prizes[] = ['id' => "p{$i}", 'name' => "景品{$i}"];
        }
        return $prizes;
    }

    /**
     * 先頭から $kinds 種類を1個ずつ持っている状態を作る
     */
    private static function stateWith(Gacha $gacha, int $kinds): array
    {
        $state = $gacha->emptyState();
        for ($i = 0; $i < $kinds; $i++) {
            $state['owned']["p{$i}"] = 1;
        }
        return $state;
    }

    // ---- コンプまでの平均回数 ----

    public function testExpectedPullsWithoutSensorIsCouponCollector(): void
    {
        // 普通のガチャ（クーポンコレクター問題）は約29.3回
        $this->assertEqualsWithDelta(29.29, Gacha::expectedPulls(10, 0.0), 0.01);
    }

    public function testExpectedPullsWithDecay30Percent(): void
    {
        // 減少率30%は約354回
        $this->assertEqualsWithDelta(354, Gacha::expectedPulls(10, 0.3), 1);
    }

    // ---- 平均回数から減少率を決める ----

    /**
     * @return array<string, array{float, float}>
     */
    public static function targetProvider(): array
    {
        return [
            '100回'  => [100, 0.177],
            '200回'  => [200, 0.248],
            '500回'  => [500, 0.329],
            '1000回' => [1000, 0.382],
        ];
    }

    /**
     * @dataProvider targetProvider
     */
    #[DataProvider('targetProvider')]
    public function testDecayForTarget(float $target, float $decay): void
    {
        $this->assertEqualsWithDelta($decay, Gacha::decayForTarget(10, $target), 0.001);
    }

    public function testDecayForTargetRoundTrip(): void
    {
        // 求めた減少率で計算し直すと、目標の回数に戻る
        $decay = Gacha::decayForTarget(10, 500);
        $this->assertEqualsWithDelta(500, Gacha::expectedPulls(10, $decay), 1e-6);
    }

    public function testDecayForTargetBelowMinimumThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Gacha::decayForTarget(10, 20);
    }

    public function testWithTarget(): void
    {
        $gacha = Gacha::withTarget(self::prizes(), 500);
        $this->assertEqualsWithDelta(0.329, $gacha->decay(), 0.001);
    }

    // ---- 確率 ----

    public function testRatesSumToOne(): void
    {
        $gacha = new Gacha(self::prizes(), 0.3);
        for ($kinds = 0; $kinds <= 10; $kinds++) {
            $rates = $gacha->rates(self::stateWith($gacha, $kinds));
            $this->assertEqualsWithDelta(1.0, array_sum($rates), 1e-12);
        }
    }

    public function testNewChanceWithFiveOwned(): void
    {
        // 5種類持っているとき、新しい景品が出る確率は 14.4%
        $gacha = new Gacha(self::prizes(), 0.3);
        $this->assertEqualsWithDelta(0.144, $gacha->newChance(self::stateWith($gacha, 5)), 0.001);
    }

    public function testLastOneIsHardToGet(): void
    {
        // 9種類持っているとき、最後の1個は 0.45%、持っている景品はそれぞれ 11.1%
        $gacha = new Gacha(self::prizes(), 0.3);
        $rates = $gacha->rates(self::stateWith($gacha, 9));

        $this->assertEqualsWithDelta(0.0045, $rates['p9'], 0.0001);
        $this->assertEqualsWithDelta(0.111, $rates['p0'], 0.001);
    }

    public function testWithoutSensorAllRatesAreEqual(): void
    {
        $gacha = new Gacha(self::prizes(), 0.0);
        foreach ($gacha->rates(self::stateWith($gacha, 7)) as $rate) {
            $this->assertEqualsWithDelta(0.1, $rate, 1e-12);
        }
    }

    // ---- 引く ----

    public function testDrawUpdatesState(): void
    {
        $gacha = new Gacha(self::prizes(), 0.3);
        $state = $gacha->emptyState();

        $results = $gacha->draw($state, 10);

        $this->assertCount(10, $results);
        $this->assertSame(10, $state['pulls']);
        $this->assertSame(10, array_sum($state['owned']));
        // 1回目は必ず新しい景品
        $this->assertTrue($results[0]['is_new']);
        // is_new の数と、持っている種類数が一致する
        $newCount = count(array_filter($results, fn(array $r) => $r['is_new']));
        $this->assertSame($gacha->kinds($state), $newCount);
    }

    public function testDrawUntilComplete(): void
    {
        $gacha = new Gacha(self::prizes(), 0.0);
        $state = $gacha->emptyState();

        while (!$gacha->isComplete($state)) {
            $gacha->draw($state);
            $this->assertLessThan(100000, $state['pulls']);
        }
        $this->assertSame(10, $gacha->kinds($state));
    }

    // ---- 入力チェック ----

    public function testInvalidDecayThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Gacha(self::prizes(), 1.0);
    }

    public function testNegativeDecayThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Gacha(self::prizes(), -0.1);
    }
}
