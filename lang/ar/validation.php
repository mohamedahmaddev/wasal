<?php

return [
    'required' => 'حقل :attribute مطلوب.',
    'email' => ':attribute لازم يكون إيميل صحيح.',
    'unique' => ':attribute ده مستخدم قبل كده.',
    'confirmed' => 'تأكيد :attribute مش متطابق.',
    'image' => ':attribute لازم تكون صورة.',
    'alpha_dash' => ':attribute يبقى حروف وأرقام وشرطات بس.',
    'min' => ['string' => ':attribute لازم يكون :min حروف على الأقل.'],
    'max' => ['string' => ':attribute لازم ميزيدش عن :max حرف.', 'file' => ':attribute لازم ميزيدش عن :max كيلوبايت.'],

    'attributes' => [
        'name' => 'الاسم',
        'username' => 'اسم المستخدم',
        'email' => 'الإيميل',
        'password' => 'الباسورد',
        'login' => 'بيانات الدخول',
        'body' => 'النص',
        'image' => 'الصورة',
        'avatar' => 'الصورة الشخصية',
        'bio' => 'النبذة',
    ],
];
