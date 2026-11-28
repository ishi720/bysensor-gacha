# 物欲センサーガチャ

集めるほど、まだ持っていない景品が出にくくなるガチャの確率計算です。PHP 8.0 以降で動きます。

## 確率のルール

新しい種類を手に入れるたびに、持っていない景品の出やすさを (1 − 減少率) 倍していきます。

- 持っている景品の出やすさ：1
- 持っていない景品の出やすさ：(1 − 減少率) を、持っている種類数ぶん掛けた値

全部の景品の出やすさを足して、その中での割合が確率になります。
減少率 0 のときは、普通のガチャ（全景品が同じ確率）と同じです。

## インストール

```bash
composer require ishi720/bysensor-gacha
```

## 使い方

```php
require 'vendor/autoload.php';

use Ishi720\BysensorGacha\Gacha;

$prizes = [
    ['id' => 'cat',      'name' => 'ねこ'],
    ['id' => 'star',     'name' => 'ほし'],
    ['id' => 'heart',    'name' => 'ハート'],
    ['id' => 'moon',     'name' => 'みかづき'],
    ['id' => 'drop',     'name' => 'しずく'],
    ['id' => 'clover',   'name' => 'クローバー'],
    ['id' => 'fish',     'name' => 'さかな'],
    ['id' => 'mushroom', 'name' => 'きのこ'],
    ['id' => 'bolt',     'name' => 'いなずま'],
    ['id' => 'crown',    'name' => 'おうかん'],
];

// 減少率30%で作る
$gacha = new Gacha($prizes, 0.3);

// または、コンプまでの平均回数で作る（この場合は減少率が自動で決まる）
$gacha = Gacha::withTarget($prizes, 500);

// 10回引く
$state = $gacha->emptyState();
$results = $gacha->draw($state, 10);

$gacha->rates($state);      // 景品ごとの、次の1回の確率
$gacha->newChance($state);  // 次の1回で、まだ持っていない景品が出る確率
$gacha->isComplete($state); // 全種類そろったか
```

## 主なメソッド

| メソッド | 内容 |
|:-|:-|
| `draw(&$state, $count)` | `$count` 回引いて、結果を返す。`$state` も更新される |
| `rates($state)` | 景品ごとの確率（合計 1） |
| `newChance($state)` | まだ持っていない景品が出る確率 |
| `Gacha::expectedPulls($n, $decay)` | 景品 `$n` 種類、減少率 `$decay` のときの、コンプまでの平均回数 |
| `Gacha::decayForTarget($n, $target)` | コンプまでの平均回数が `$target` 回になる減少率 |

## テスト

```bash
composer install
composer test
```

## 目安（景品10種類）

| コンプまでの平均回数 | 減少率 | 最後の1個が出る確率 |
|-:|-:|-:|
| 29.3回（普通のガチャ） | 0% | 10.0% |
| 100回 | 17.7% | 1.90% |
| 200回 | 24.8% | 0.85% |
| 354回 | 30.0% | 0.45% |
| 500回 | 32.9% | 0.31% |
| 1000回 | 38.2% | 0.15% |


## 注意

ネタ実装です。実際のサービスで、表示している確率と違う確率操作を行うと、景品表示法のガイドラインで問題になりますのでご注意ください。

## ライセンス

MIT
