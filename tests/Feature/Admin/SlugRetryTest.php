<?php

use App\Domain\Catalog\Actions\CreateProduct;
use App\Domain\Catalog\Actions\ManageCategory;
use App\Domain\Catalog\Actions\ManageTag;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\SlugGenerator;
use App\Domain\Catalog\Services\SlugRetry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** Simulates the check-then-insert race: first call hands out a slug that is already taken, later calls a free one. */
function racingGenerator(string $taken): SlugGenerator
{
    return new class($taken) extends SlugGenerator
    {
        public int $calls = 0;

        public function __construct(private string $taken) {}

        public function forModel(string $modelClass, string $name, ?int $ignoreId = null): string
        {
            return $this->calls++ === 0 ? $this->taken : $this->taken.'-2';
        }
    };
}

it('retries product creation after a slug unique-violation', function () {
    Product::factory()->create(['slug' => 'race']);
    $gen = racingGenerator('race');
    app()->instance(SlugGenerator::class, $gen);

    $p = app(CreateProduct::class)->handle(roleUser('admin'), ['name' => 'Race', 'status' => 'draft', 'pricing_model' => 'free', 'product_type' => 'saas']);

    expect($p->slug)->toBe('race-2')->and($gen->calls)->toBe(2);
});

it('retries category and tag creation after a slug unique-violation', function () {
    Category::factory()->create(['slug' => 'race']);
    Tag::factory()->create(['slug' => 'race']);
    app()->instance(SlugGenerator::class, racingGenerator('race'));
    $c = app(ManageCategory::class)->create(roleUser('admin'), ['name' => 'Race']);
    app()->instance(SlugGenerator::class, racingGenerator('race'));
    $t = app(ManageTag::class)->create(roleUser('admin'), ['name' => 'Racer']);

    expect($c->slug)->toBe('race-2')->and($t->slug)->toBe('race-2');
});

it('gives up after 3 attempts with a validation error on slug', function () {
    $attempts = 0;
    $run = function () use (&$attempts) {
        return SlugRetry::run(function () use (&$attempts) {
            $attempts++;
            throw new UniqueConstraintViolationException('pgsql', 'insert into products', [], new Exception('products_slug_unique'));
        });
    };

    expect($run)->toThrow(ValidationException::class)->and($attempts)->toBe(3);
});

it('does not retry when the slug was supplied explicitly', function () {
    $attempts = 0;
    $run = function () use (&$attempts) {
        return SlugRetry::run(function () use (&$attempts) {
            $attempts++;
            throw new UniqueConstraintViolationException('pgsql', 'insert', [], new Exception('products_slug_unique'));
        }, regenerates: false);
    };
    expect($run)->toThrow(ValidationException::class);

    expect($attempts)->toBe(1);
});

it('does not swallow unrelated unique violations', function () {
    expect(fn () => SlugRetry::run(function () {
        throw new UniqueConstraintViolationException('pgsql', 'insert', [], new Exception('users_email_unique'));
    }))->toThrow(UniqueConstraintViolationException::class);
});

it('only treats slug unique constraints as slug collisions', function () {
    expect(fn () => SlugRetry::run(function () {
        throw new UniqueConstraintViolationException('pgsql', 'insert', [], new Exception('duplicate key value violates unique constraint "products_name_unique" DETAIL: slug'));
    }))->toThrow(UniqueConstraintViolationException::class);
});
