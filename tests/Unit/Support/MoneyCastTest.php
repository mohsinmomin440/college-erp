<?php

declare(strict_types=1);

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->model = new class extends Model
    {
        protected $guarded = [];

        protected function casts(): array
        {
            return ['amount_paise' => MoneyCast::class];
        }
    };
});

it('stores Money and integers as integer paise', function () {
    $this->model->amount_paise = Money::fromRupees('12.34');
    expect($this->model->getAttributes()['amount_paise'])->toBe(1234);

    $this->model->amount_paise = 500;
    expect($this->model->getAttributes()['amount_paise'])->toBe(500);
});

it('reads integer paise back as Money', function () {
    $this->model->setRawAttributes(['amount_paise' => '1999']);

    expect($this->model->amount_paise)->toBeInstanceOf(Money::class)
        ->and($this->model->amount_paise->paise)->toBe(1999);
});

it('keeps null as null', function () {
    $this->model->amount_paise = null;

    expect($this->model->getAttributes()['amount_paise'])->toBeNull()
        ->and($this->model->amount_paise)->toBeNull();
});

it('refuses floats and strings', function (mixed $value) {
    $this->model->amount_paise = $value;
})->throws(InvalidArgumentException::class)->with([12.5, '12.50']);
