<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => ':attribute গ্রহণ করতে হবে।',
    'accepted_if' => ':other :value হলে :attribute গ্রহণ করতে হবে।',
    'active_url' => ':attribute একটি সঠিক URL হতে হবে।',
    'after' => ':attribute অবশ্যই :date তারিখের পরে হতে হবে।',
    'after_or_equal' => ':attribute অবশ্যই :date বা তার পরের তারিখ হতে হবে।',
    'alpha' => ':attribute শুধু অক্ষর দিয়ে লিখতে হবে।',
    'alpha_dash' => ':attribute শুধু অক্ষর, সংখ্যা, ড্যাশ ও আন্ডারস্কোর দিয়ে লিখতে হবে।',
    'alpha_num' => ':attribute শুধু অক্ষর ও সংখ্যা দিয়ে লিখতে হবে।',
    'any_of' => ':attribute সঠিক নয়।',
    'array' => ':attribute একটি অ্যারে হতে হবে।',
    'ascii' => ':attribute শুধু সিঙ্গেল-বাইট অক্ষর, সংখ্যা ও চিহ্ন দিয়ে লিখতে হবে।',
    'before' => ':attribute অবশ্যই :date তারিখের আগে হতে হবে।',
    'before_or_equal' => ':attribute অবশ্যই :date বা তার আগের তারিখ হতে হবে।',
    'between' => [
        'array' => ':attribute ঘরে :min থেকে :max টি আইটেম থাকতে হবে।',
        'file' => ':attribute :min থেকে :max কিলোবাইট পর্যন্ত হতে হবে।',
        'numeric' => ':attribute :min থেকে :max পর্যন্ত হতে হবে।',
        'string' => ':attribute :min থেকে :max অক্ষর পর্যন্ত হতে হবে।',
    ],
    'boolean' => ':attribute সত্য বা মিথ্যা হতে হবে।',
    'can' => ':attribute ঘরে অননুমোদিত মান আছে।',
    'confirmed' => ':attribute নিশ্চিতকরণ মিলছে না।',
    'contains' => ':attribute ঘরে একটি প্রয়োজনীয় মান নেই।',
    'current_password' => 'পাসওয়ার্ডটি সঠিক নয়।',
    'date' => ':attribute একটি সঠিক তারিখ হতে হবে।',
    'date_equals' => ':attribute অবশ্যই :date তারিখ হতে হবে।',
    'date_format' => ':attribute অবশ্যই :format ফরম্যাটে হতে হবে।',
    'decimal' => ':attribute ঘরে দশমিকের পর :decimal অঙ্ক থাকতে হবে।',
    'declined' => ':attribute প্রত্যাখ্যান করতে হবে।',
    'declined_if' => ':other :value হলে :attribute প্রত্যাখ্যান করতে হবে।',
    'different' => ':attribute এবং :other আলাদা হতে হবে।',
    'digits' => ':attribute অবশ্যই :digits অঙ্কের হতে হবে।',
    'digits_between' => ':attribute :min থেকে :max অঙ্ক পর্যন্ত হতে হবে।',
    'dimensions' => ':attribute ছবির মাপ সঠিক নয়।',
    'distinct' => ':attribute ঘরে একই মান একাধিকবার আছে।',
    'doesnt_contain' => ':attribute ঘরে এগুলোর কোনোটি থাকা যাবে না: :values।',
    'doesnt_end_with' => ':attribute এগুলোর কোনোটি দিয়ে শেষ হতে পারবে না: :values।',
    'doesnt_start_with' => ':attribute এগুলোর কোনোটি দিয়ে শুরু হতে পারবে না: :values।',
    'email' => ':attribute একটি সঠিক ইমেইল ঠিকানা হতে হবে।',
    'encoding' => ':attribute অবশ্যই :encoding এনকোডিংয়ে হতে হবে।',
    'ends_with' => ':attribute এগুলোর যেকোনো একটি দিয়ে শেষ হতে হবে: :values।',
    'enum' => 'নির্বাচিত :attribute সঠিক নয়।',
    'exists' => 'নির্বাচিত :attribute সঠিক নয়।',
    'extensions' => ':attribute ফাইলের এক্সটেনশন এগুলোর একটি হতে হবে: :values।',
    'file' => ':attribute একটি ফাইল হতে হবে।',
    'filled' => ':attribute ঘরে একটি মান দিতে হবে।',
    'gt' => [
        'array' => ':attribute ঘরে :value টির বেশি আইটেম থাকতে হবে।',
        'file' => ':attribute :value কিলোবাইটের বেশি হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value থেকে বেশি হতে হবে।',
        'string' => ':attribute :value অক্ষরের বেশি হতে হবে।',
    ],
    'gte' => [
        'array' => ':attribute ঘরে :value টি বা তার বেশি আইটেম থাকতে হবে।',
        'file' => ':attribute :value কিলোবাইট বা তার বেশি হতে হবে।',
        'numeric' => ':attribute :value বা তার বেশি হতে হবে।',
        'string' => ':attribute :value অক্ষর বা তার বেশি হতে হবে।',
    ],
    'hex_color' => ':attribute একটি সঠিক হেক্সাডেসিমেল রং হতে হবে।',
    'image' => ':attribute একটি ছবি হতে হবে।',
    'in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'in_array' => ':attribute অবশ্যই :other ঘরে থাকতে হবে।',
    'in_array_keys' => ':attribute ঘরে এই কী-গুলোর অন্তত একটি থাকতে হবে: :values।',
    'integer' => ':attribute একটি পূর্ণসংখ্যা হতে হবে।',
    'ip' => ':attribute একটি সঠিক IP ঠিকানা হতে হবে।',
    'ipv4' => ':attribute একটি সঠিক IPv4 ঠিকানা হতে হবে।',
    'ipv6' => ':attribute একটি সঠিক IPv6 ঠিকানা হতে হবে।',
    'json' => ':attribute একটি সঠিক JSON স্ট্রিং হতে হবে।',
    'list' => ':attribute একটি তালিকা হতে হবে।',
    'lowercase' => ':attribute ছোট হাতের অক্ষরে হতে হবে।',
    'lt' => [
        'array' => ':attribute ঘরে :value টির কম আইটেম থাকতে হবে।',
        'file' => ':attribute :value কিলোবাইটের কম হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value থেকে কম হতে হবে।',
        'string' => ':attribute :value অক্ষরের কম হতে হবে।',
    ],
    'lte' => [
        'array' => ':attribute ঘরে :value টির বেশি আইটেম থাকা যাবে না।',
        'file' => ':attribute :value কিলোবাইট বা তার কম হতে হবে।',
        'numeric' => ':attribute :value বা তার কম হতে হবে।',
        'string' => ':attribute :value অক্ষর বা তার কম হতে হবে।',
    ],
    'mac_address' => ':attribute একটি সঠিক MAC ঠিকানা হতে হবে।',
    'max' => [
        'array' => ':attribute ঘরে :max টির বেশি আইটেম থাকা যাবে না।',
        'file' => ':attribute :max কিলোবাইটের বেশি হতে পারবে না।',
        'numeric' => ':attribute :max থেকে বেশি হতে পারবে না।',
        'string' => ':attribute :max অক্ষরের বেশি হতে পারবে না।',
    ],
    'max_digits' => ':attribute ঘরে :max অঙ্কের বেশি থাকা যাবে না।',
    'mimes' => ':attribute এই ধরনের ফাইল হতে হবে: :values।',
    'mimetypes' => ':attribute এই ধরনের ফাইল হতে হবে: :values।',
    'min' => [
        'array' => ':attribute ঘরে অন্তত :min টি আইটেম থাকতে হবে।',
        'file' => ':attribute অন্তত :min কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অন্তত :min হতে হবে।',
        'string' => ':attribute অন্তত :min অক্ষরের হতে হবে।',
    ],
    'min_digits' => ':attribute ঘরে অন্তত :min অঙ্ক থাকতে হবে।',
    'missing' => ':attribute থাকা যাবে না।',
    'missing_if' => ':other :value হলে :attribute থাকা যাবে না।',
    'missing_unless' => ':other :value না হলে :attribute থাকা যাবে না।',
    'missing_with' => ':values থাকলে :attribute থাকা যাবে না।',
    'missing_with_all' => ':values সবগুলো থাকলে :attribute থাকা যাবে না।',
    'multiple_of' => ':attribute অবশ্যই :value দিয়ে বিভাজ্য হতে হবে।',
    'not_in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'not_regex' => ':attribute ফরম্যাট সঠিক নয়।',
    'numeric' => ':attribute একটি সংখ্যা হতে হবে।',
    'password' => [
        'letters' => ':attribute ঘরে অন্তত একটি অক্ষর থাকতে হবে।',
        'mixed' => ':attribute ঘরে অন্তত একটি বড় হাতের ও একটি ছোট হাতের অক্ষর থাকতে হবে।',
        'numbers' => ':attribute ঘরে অন্তত একটি সংখ্যা থাকতে হবে।',
        'symbols' => ':attribute ঘরে অন্তত একটি চিহ্ন থাকতে হবে।',
        'uncompromised' => 'এই :attribute একটি ডেটা ফাঁসের ঘটনায় পাওয়া গেছে। অন্য একটি :attribute বেছে নিন।',
    ],
    'present' => ':attribute উপস্থিত থাকতে হবে।',
    'present_if' => ':other :value হলে :attribute উপস্থিত থাকতে হবে।',
    'present_unless' => ':other :value না হলে :attribute উপস্থিত থাকতে হবে।',
    'present_with' => ':values থাকলে :attribute উপস্থিত থাকতে হবে।',
    'present_with_all' => ':values সবগুলো থাকলে :attribute উপস্থিত থাকতে হবে।',
    'prohibited' => ':attribute দেওয়া যাবে না।',
    'prohibited_if' => ':other :value হলে :attribute দেওয়া যাবে না।',
    'prohibited_if_accepted' => ':other গ্রহণ করা হলে :attribute দেওয়া যাবে না।',
    'prohibited_if_declined' => ':other প্রত্যাখ্যান করা হলে :attribute দেওয়া যাবে না।',
    'prohibited_unless' => ':other যদি :values-এর মধ্যে না থাকে, তাহলে :attribute দেওয়া যাবে না।',
    'prohibits' => ':attribute থাকলে :other দেওয়া যাবে না।',
    'regex' => ':attribute ফরম্যাট সঠিক নয়।',
    'required' => ':attribute দিতে হবে।',
    'required_array_keys' => ':attribute ঘরে এগুলোর তথ্য থাকতে হবে: :values।',
    'required_if' => ':other :value হলে :attribute দিতে হবে।',
    'required_if_accepted' => ':other গ্রহণ করা হলে :attribute দিতে হবে।',
    'required_if_declined' => ':other প্রত্যাখ্যান করা হলে :attribute দিতে হবে।',
    'required_unless' => ':other যদি :values-এর মধ্যে না থাকে, তাহলে :attribute দিতে হবে।',
    'required_with' => ':values থাকলে :attribute দিতে হবে।',
    'required_with_all' => ':values সবগুলো থাকলে :attribute দিতে হবে।',
    'required_without' => ':values না থাকলে :attribute দিতে হবে।',
    'required_without_all' => ':values-এর কোনোটিই না থাকলে :attribute দিতে হবে।',
    'same' => ':attribute এবং :other অবশ্যই একই হতে হবে।',
    'size' => [
        'array' => ':attribute ঘরে :size টি আইটেম থাকতে হবে।',
        'file' => ':attribute অবশ্যই :size কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অবশ্যই :size হতে হবে।',
        'string' => ':attribute অবশ্যই :size অক্ষরের হতে হবে।',
    ],
    'starts_with' => ':attribute এগুলোর যেকোনো একটি দিয়ে শুরু হতে হবে: :values।',
    'string' => ':attribute অবশ্যই লেখা (টেক্সট) হতে হবে।',
    'timezone' => ':attribute একটি সঠিক টাইমজোন হতে হবে।',
    'unique' => 'এই :attribute আগেই ব্যবহার করা হয়েছে।',
    'uploaded' => ':attribute আপলোড করা যায়নি।',
    'uppercase' => ':attribute বড় হাতের অক্ষরে হতে হবে।',
    'url' => ':attribute একটি সঠিক URL হতে হবে।',
    'ulid' => ':attribute একটি সঠিক ULID হতে হবে।',
    'uuid' => ':attribute একটি সঠিক UUID হতে হবে।',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
        'referral_code' => [
            'exists' => 'এই রেফারেল কোডটি সঠিক নয়। কোডটি যাচাই করুন বা ঘরটি খালি রাখুন।',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [
        'address' => 'ঠিকানা',
        'name' => 'নাম',
        'email' => 'ইমেইল',
        'phone' => 'ফোন নম্বর',
        'country_code' => 'দেশের কোড',
        'code' => 'কোড',
        'password' => 'পাসওয়ার্ড',
        'reason' => 'কারণ',
        'message' => 'মেসেজ',
        'amount' => 'পরিমাণ',
        'description' => 'বিবরণ',
        'subject' => 'বিষয়',
        'title' => 'শিরোনাম',
        'category' => 'বিষয়ের ধরন',
        'date_of_birth' => 'জন্ম তারিখ',
        'city_id' => 'শহর',
        'plate_number' => 'নম্বর প্লেট',
        'make' => 'ব্র্যান্ড',
        'model' => 'মডেল',
        'year' => 'সাল',
        'color' => 'রং',
        'vehicle_type_id' => 'গাড়ির ধরন',
        'pickup_note' => 'ড্রাইভারের জন্য নোট',
        'passenger_name' => 'যাত্রীর নাম',
        'passenger_phone' => 'যাত্রীর ফোন নম্বর',
        'scheduled_at' => 'পিকআপের সময়',
        'rental_hours' => 'রেন্টালের ঘণ্টা',
        'rating' => 'রেটিং',
        'review' => 'রিভিউ',
        'contact_phone' => 'যোগাযোগের ফোন নম্বর',
        'item_name' => 'জিনিসের নাম',
        'account_number' => 'অ্যাকাউন্ট নম্বর',
        'account_name' => 'অ্যাকাউন্টধারীর নাম',
        'bank_name' => 'ব্যাংকের নাম',
    ],

];
