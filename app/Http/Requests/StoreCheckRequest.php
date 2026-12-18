<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCheck;
use App\Models\Check;
use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCheckRequest extends FormRequest
{
    use ValidatesCheck;

    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event && ($this->user()?->can('create', [Check::class, $event]) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->checkRules();
    }
}
