<?php

namespace Database\Seeders\Data;

/*
| Realistic Egyptian personal names (Muslim + Coptic mix, male + female)
| plus a Latin transliteration map used to build unique English emails.
| Fictional combinations only.
*/
class EgyptianNames
{
    public const MALE_FIRST = [
        'محمد', 'أحمد', 'محمود', 'مصطفى', 'إبراهيم', 'السيد', 'كريم', 'حسام', 'وليد', 'أشرف',
        'عماد', 'هاني', 'تامر', 'شريف', 'خالد', 'رمضان', 'سعيد', 'فتحي', 'عادل', 'ياسر',
        'طارق', 'وائل', 'سامح', 'أيمن', 'علاء', 'مدحت', 'ناصر', 'جمال', 'فوزي', 'عبد الله',
        'عبد الرحمن', 'عبد العزيز', 'عبد النبي', 'عبد التواب', 'صبحي', 'رجب', 'شعبان', 'عيد',
        'مينا', 'جرجس', 'كيرلس', 'بيشوي', 'أبانوب', 'شنودة', 'توفيق', 'فايز', 'عادل', 'سمير',
        'رضا', 'حمدي', 'سيد', 'جمعة', 'خميس', 'عرفة', 'بدوي', 'دسوقي', 'شرقاوي', 'منوفي',
    ];

    public const FEMALE_FIRST = [
        'منى', 'فاطمة', 'عائشة', 'هبة', 'دينا', 'سارة', 'نور', 'مريم', 'زينب', 'أم محمد',
        'أم أحمد', 'سعاد', 'نادية', 'فايزة', 'عزة', 'ماجدة', 'سهير', 'ليلى', 'نجلاء', 'رانيا',
        'دعاء', 'آية', 'إسراء', 'شيماء', 'رحاب', 'غادة', 'هالة', 'منال', 'عبير', 'ياسمين',
        'مارينا', 'مارسيل', 'دميانة', 'فيرونيكا', 'ميرنا', 'كريستين', 'إيريني', 'تريزا',
        'حنان', 'سلوى', 'فوزية', 'اعتماد', 'نعيمة', 'زينات', 'كريمة', 'عواطف',
    ];

    public const FATHERS = [
        'محمد', 'أحمد', 'السيد', 'عبد الله', 'إبراهيم', 'حسن', 'علي', 'فؤاد', 'رمضان', 'سالم',
        'عبد الرحمن', 'عبد العزيز', 'عبد النبي', 'توفيق', 'جرجس', 'عياد', 'حنا', 'فهمي', 'رزق', 'غانم',
    ];

    public const FAMILIES = [
        'المصري', 'حسن', 'علي', 'إبراهيم', 'الشرقاوي', 'البحيري', 'النجار', 'الحداد', 'عبد الرحمن',
        'فؤاد', 'سالم', 'غانم', 'الخطيب', 'الشريف', 'بركات', 'عوض', 'حماد', 'الدسوقي', 'الفيومي',
        'المنوفي', 'الصعيدي', 'القاضي', 'عبد النبي', 'أبو العلا', 'شعبان', 'الجرجاوي', 'العياد',
        'حنا', 'ساويرس', 'غالي', 'بطرس', 'فرج', 'مسعود', 'خليل', 'عبد الملك', 'سلطان', 'الطنطاوي',
        'الزقازيقي', 'المنصوري', 'السويسي', 'البورسعيدي', 'الأسواني', 'الأقصري', 'الفيومي', 'الجيوشي',
    ];

    /** Arabic first name => Latin transliteration for email handles. */
    public const TRANSLIT = [
        'محمد' => 'mohamed', 'أحمد' => 'ahmed', 'محمود' => 'mahmoud', 'مصطفى' => 'mostafa',
        'إبراهيم' => 'ibrahim', 'السيد' => 'elsayed', 'كريم' => 'karim', 'حسام' => 'hossam',
        'وليد' => 'walid', 'أشرف' => 'ashraf', 'عماد' => 'emad', 'هاني' => 'hany',
        'تامر' => 'tamer', 'شريف' => 'sherif', 'خالد' => 'khaled', 'رمضان' => 'ramadan',
        'سعيد' => 'saeed', 'فتحي' => 'fathy', 'عادل' => 'adel', 'ياسر' => 'yasser',
        'طارق' => 'tarek', 'وائل' => 'wael', 'سامح' => 'sameh', 'أيمن' => 'ayman',
        'علاء' => 'alaa', 'مدحت' => 'medhat', 'ناصر' => 'nasser', 'جمال' => 'gamal',
        'فوزي' => 'fawzy', 'صبحي' => 'sobhy', 'رجب' => 'ragab', 'شعبان' => 'shaaban',
        'عيد' => 'eid', 'مينا' => 'mina', 'جرجس' => 'girgis', 'كيرلس' => 'kirollos',
        'بيشوي' => 'bishoy', 'أبانوب' => 'abanob', 'شنودة' => 'shenouda', 'توفيق' => 'tawfik',
        'فايز' => 'fayez', 'سمير' => 'samir', 'رضا' => 'reda', 'حمدي' => 'hamdy',
        'سيد' => 'sayed', 'جمعة' => 'gomaa', 'خميس' => 'khamis', 'عرفة' => 'arafa',
        'بدوي' => 'badawy', 'دسوقي' => 'desouky', 'شرقاوي' => 'sharkawy', 'منوفي' => 'menoufy',
        'عبد الله' => 'abdullah', 'عبد الرحمن' => 'abdelrahman', 'عبد العزيز' => 'abdelaziz',
        'عبد النبي' => 'abdelnaby', 'عبد التواب' => 'abdeltawab',
        'منى' => 'mona', 'فاطمة' => 'fatma', 'عائشة' => 'aisha', 'هبة' => 'heba',
        'دينا' => 'dina', 'سارة' => 'sara', 'نور' => 'nour', 'مريم' => 'mariam',
        'زينب' => 'zeinab', 'سعاد' => 'souad', 'نادية' => 'nadia', 'فايزة' => 'fayza',
        'عزة' => 'azza', 'ماجدة' => 'magda', 'سهير' => 'soheir', 'ليلى' => 'laila',
        'نجلاء' => 'naglaa', 'رانيا' => 'rania', 'دعاء' => 'doaa', 'آية' => 'aya',
        'إسراء' => 'esraa', 'شيماء' => 'shaimaa', 'رحاب' => 'rehab', 'غادة' => 'ghada',
        'هالة' => 'hala', 'منال' => 'manal', 'عبير' => 'abeer', 'ياسمين' => 'yasmin',
        'دميانة' => 'damiana', 'فيرونيكا' => 'veronica', 'ميرنا' => 'mirna',
        'كريستين' => 'christine', 'إيريني' => 'irene', 'تريزا' => 'teresa',
        'حنان' => 'hanan', 'سلوى' => 'salwa', 'فوزية' => 'fawzia', 'اعتماد' => 'etmad',
        'نعيمة' => 'naima', 'زينات' => 'zinat', 'كريمة' => 'karima', 'عواطف' => 'awatef',
        'أم محمد' => 'om.mohamed', 'أم أحمد' => 'om.ahmed',
    ];

    public const FAMILY_TRANSLIT = [
        'المصري' => 'elmasry', 'حسن' => 'hassan', 'علي' => 'ali', 'إبراهيم' => 'ibrahim',
        'الشرقاوي' => 'elsharkawy', 'البحيري' => 'elbeheiry', 'النجار' => 'elnaggar',
        'الحداد' => 'elhaddad', 'عبد الرحمن' => 'abdelrahman', 'فؤاد' => 'fouad',
        'سالم' => 'salem', 'غانم' => 'ghanem', 'الخطيب' => 'elkhatib', 'الشريف' => 'elsherif',
        'بركات' => 'barakat', 'عوض' => 'awad', 'حماد' => 'hammad', 'الدسوقي' => 'eldessouky',
        'الفيومي' => 'elfayoumy', 'المنوفي' => 'elmenoufy', 'الصعيدي' => 'elsaeedy',
        'القاضي' => 'elkady', 'عبد النبي' => 'abdelnaby', 'أبو العلا' => 'abol ela',
        'شعبان' => 'shaaban', 'حنا' => 'hanna', 'غالي' => 'ghaly', 'بطرس' => 'botros',
        'فرج' => 'farag', 'مسعود' => 'masoud', 'خليل' => 'khalil', 'سلطان' => 'soltan',
        'الطنطاوي' => 'eltantawy', 'المنصوري' => 'elmansoury', 'السويسي' => 'elsueisy',
        'الأسواني' => 'elaswany', 'الأقصري' => 'eloksory', 'الجيوشي' => 'elgeoushy',
    ];

    public const EMAIL_DOMAINS = [
        'gmail.com', 'gmail.com', 'gmail.com', 'gmail.com', 'gmail.com',
        'yahoo.com', 'yahoo.com', 'outlook.com', 'hotmail.com',
        'gmail.com.eg', 'yahoo.com.eg', 'outlook.com.eg', 'tedata.net.eg', 'link.net',
    ];

    public static function transliterate(string $arabic): string
    {
        return self::TRANSLIT[$arabic] ?? 'user';
    }

    public static function transliterateFamily(string $arabic): string
    {
        return self::FAMILY_TRANSLIT[$arabic] ?? 'family';
    }
}
