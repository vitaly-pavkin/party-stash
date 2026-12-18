<?php

namespace App\Http\Requests\Concerns;

use App\Models\Event;
use App\Support\Currencies;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @mixin FormRequest
 */
trait ValidatesCheck
{
    protected function prepareForValidation(): void
    {
        $amount = $this->input('amount');

        if (is_string($amount)) {
            $amount = str_replace(',', '.', trim($amount));
        }

        $description = $this->input('description');
        $participants = $this->input('participants');

        if (is_array($participants)) {
            $participants = array_map(function (mixed $participant): mixed {
                if (! is_array($participant)) {
                    return $participant;
                }

                $participant['headcount'] = (int) ($participant['headcount'] ?? 1);

                return $participant;
            }, $participants);
        }

        $this->merge([
            'amount' => $amount,
            'description' => $description === '' ? null : $description,
            'participants' => $participants,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'currency' => ['required', 'string', Rule::in(Currencies::codes())],
            'payer_id' => ['required', 'integer'],
            'participants' => ['required', 'array', 'min:1'],
            'participants.*.id' => ['required', 'integer', 'distinct'],
            'participants.*.headcount' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Укажите название чека.',
            'amount.required' => 'Укажите сумму.',
            'amount.regex' => 'Сумма может содержать не больше двух знаков после запятой.',
            'amount.min' => 'Сумма должна быть больше нуля.',
            'currency.in' => 'Выберите валюту из списка.',
            'payer_id.required' => 'Выберите, кто заплатил.',
            'participants.required' => 'Выберите, на кого делить чек.',
            'participants.min' => 'Выберите хотя бы одного человека.',
            'participants.*.headcount.min' => 'Человек считается хотя бы за одного.',
            'participants.*.headcount.max' => 'Один участник может считаться не больше чем за 10 человек.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Event $event */
            $event = $this->route('event');
            $memberIds = $event->members()->pluck('users.id');

            if (! $memberIds->contains((int) $this->input('payer_id'))) {
                $validator->errors()->add('payer_id', 'Плательщик должен быть участником мероприятия.');
            }

            $participants = collect($this->input('participants', []))
                ->map(fn ($participant) => (int) (is_array($participant) ? ($participant['id'] ?? 0) : 0));

            if ($participants->diff($memberIds)->isNotEmpty()) {
                $validator->errors()->add('participants', 'Делить можно только на участников мероприятия.');
            }
        });
    }

    public function amountCents(): int
    {
        $amount = (string) $this->validated('amount');

        if (! str_contains($amount, '.')) {
            $amount .= '.00';
        } else {
            $fraction = explode('.', $amount, 2)[1];
            $amount .= str_repeat('0', 2 - strlen($fraction));
        }

        return (int) str_replace('.', '', $amount);
    }

    /**
     * @return array<int, array{headcount: int}>
     */
    public function participantSync(): array
    {
        $sync = [];

        foreach ($this->validated('participants') as $participant) {
            $sync[(int) $participant['id']] = [
                'headcount' => (int) $participant['headcount'],
            ];
        }

        return $sync;
    }
}
