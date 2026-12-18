<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCheck;
use App\Models\Check;
use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCheckRequest extends FormRequest
{
    use ValidatesCheck;

    public function authorize(): bool
    {
        $event = $this->route('event');
        $check = $this->route('check');

        if (! $event instanceof Event || ! $check instanceof Check) {
            return false;
        }

        abort_unless($check->event_id === $event->id, 404);

        return $this->user()?->can('update', $check) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->checkRules();
    }
}
