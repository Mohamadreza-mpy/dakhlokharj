<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePurchaseConsumersRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'allocation_version' => ['required', 'string', 'size:64'],
            'share_mode' => ['required', Rule::in(['equal', 'custom'])],
            'participants' => ['required_if:share_mode,equal', 'prohibited_unless:share_mode,equal', 'list', 'min:1', 'max:100'],
            'participants.*' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations' => ['required_if:share_mode,custom', 'prohibited_unless:share_mode,custom', 'list', 'min:1', 'max:100'],
            'allocations.*' => ['required', 'array:room_member_id,amount_toman'],
            'allocations.*.room_member_id' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations.*.amount_toman' => ['required', 'integer', 'min:1', 'max:9000000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'participants.required_if' => 'حداقل یک مصرف‌کننده را انتخاب کنید.',
            'participants.min' => 'حداقل یک مصرف‌کننده را انتخاب کنید.',
            'participants.max' => 'حداکثر ۱۰۰ مصرف‌کننده می‌توانید انتخاب کنید.',
            'participants.*.distinct' => 'یک مصرف‌کننده را دوبار انتخاب نکنید.',
            'allocations.required_if' => 'سهم حداقل یک مصرف‌کننده را وارد کنید.',
            'allocations.min' => 'سهم حداقل یک مصرف‌کننده را وارد کنید.',
            'allocations.max' => 'حداکثر ۱۰۰ مصرف‌کننده می‌توانید انتخاب کنید.',
            'allocations.*.room_member_id.distinct' => 'برای هر مصرف‌کننده فقط یک سهم ثبت کنید.',
            'allocations.*.amount_toman.required' => 'سهم هر مصرف‌کننده را وارد کنید.',
            'allocations.*.amount_toman.integer' => 'سهم هر مصرف‌کننده باید عدد صحیح تومان باشد.',
            'allocations.*.amount_toman.min' => 'سهم هر مصرف‌کننده باید بیشتر از صفر باشد.',
        ];
    }
}
