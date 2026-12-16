<?php

// Arabic messages for the validation rules Pingfox uses. Anything missing
// falls back to English (APP_FALLBACK_LOCALE).

return [
    'accepted' => 'يجب قبول :attribute.',
    'alpha_dash' => ':attribute يقبل الحروف الإنجليزية والأرقام و - و _ فقط.',
    'array' => ':attribute يجب أن يكون قائمة.',
    'between' => [
        'numeric' => ':attribute يجب أن يكون بين :min و :max.',
        'string' => ':attribute يجب أن يكون بين :min و :max حرفًا.',
    ],
    'boolean' => ':attribute يجب أن يكون نعم أو لا.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'email' => ':attribute يجب أن يكون بريدًا إلكترونيًا صالحًا.',
    'enum' => 'قيمة :attribute غير صالحة.',
    'exists' => 'قيمة :attribute غير موجودة.',
    'in' => 'قيمة :attribute غير صالحة.',
    'integer' => ':attribute يجب أن يكون رقمًا صحيحًا.',
    'max' => [
        'numeric' => ':attribute يجب ألا يزيد عن :max.',
        'string' => ':attribute يجب ألا يزيد عن :max حرفًا.',
        'array' => ':attribute يجب ألا يحتوي على أكثر من :max عنصر.',
    ],
    'password' => [
        'letters' => ':attribute لازم يكون فيه حرف واحد على الأقل.',
        'mixed' => ':attribute لازم يكون فيه حروف كبيرة وصغيرة.',
        'numbers' => ':attribute لازم يكون فيه رقم واحد على الأقل.',
        'symbols' => ':attribute لازم يكون فيه رمز واحد على الأقل.',
        'uncompromised' => ':attribute ظهر في تسريب بيانات، اختار غيره.',
    ],
    'min' => [
        'numeric' => ':attribute يجب ألا يقل عن :min.',
        'string' => ':attribute يجب ألا يقل عن :min حروف.',
    ],
    'regex' => 'صيغة :attribute غير صحيحة.',
    'required' => ':attribute مطلوب.',
    'required_if' => ':attribute مطلوب.',
    'string' => ':attribute يجب أن يكون نصًا.',
    'unique' => ':attribute مستخدم من قبل.',
    'url' => ':attribute يجب أن يكون رابطًا صالحًا يبدأ بـ http أو https.',

    'attributes' => [
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
    ],
];
