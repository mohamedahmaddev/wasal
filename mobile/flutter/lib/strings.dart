/// Tiny two-language dictionary. Arabic is the default, English is the toggle.
class T {
  T(this.code);

  final String code;

  bool get isArabic => code == 'ar';

  String call(String key) => (isArabic ? _ar : _en)[key] ?? key;

  static const _ar = <String, String>{
    'app': 'وصل',
    'tagline': 'تواصل ببساطة',
    'login': 'تسجيل الدخول',
    'emailOrUser': 'الإيميل أو اسم المستخدم',
    'password': 'الباسورد',
    'signIn': 'دخول',
    'mathCheck': 'تحقق بشري',
    'answer': 'الإجابة',
    'feed': 'الرئيسية',
    'explore': 'استكشف',
    'chats': 'المحادثات',
    'alerts': 'الإشعارات',
    'profile': 'حسابي',
    'noPosts': 'مفيش بوستات لسه',
    'like': 'إعجاب',
    'comments': 'تعليقات',
    'comment': 'تعليق',
    'writeComment': 'اكتب تعليق…',
    'send': 'إرسال',
    'newPost': 'بوست جديد',
    'whatsUp': 'بتفكر في إيه؟',
    'publish': 'نشر',
    'cancel': 'إلغاء',
    'logout': 'خروج',
    'language': 'اللغة',
    'arabic': 'العربية',
    'english': 'English',
    'follow': 'متابعة',
    'following': 'بتتابع',
    'posts': 'بوست',
    'followers': 'متابع',
    'followingCount': 'يتابع',
    'markAllRead': 'علّم الكل كمقروء',
    'noAlerts': 'مفيش إشعارات',
    'noChats': 'مفيش محادثات',
    'messageHint': 'اكتب رسالة…',
    'retry': 'جرب تاني',
    'loading': 'بتحميل…',
    'error': 'حصل خطأ',
    'signedOut': 'تم الخروج',
    'now': 'الآن',
    'minute': 'د',
    'hour': 'س',
    'day': 'ي',
    'edited': 'معدّل',
    'settings': 'الإعدادات',
    'darkMode': 'الوضع الليلي',
    'emptyBio': 'مفيش بايو',
    'you': 'أنت',
    'noResults': 'مفيش نتائج',
  };

  static const _en = <String, String>{
    'app': 'Wasal',
    'tagline': 'Stay close, simply',
    'login': 'Sign in',
    'emailOrUser': 'Email or username',
    'password': 'Password',
    'signIn': 'Sign in',
    'mathCheck': 'Human check',
    'answer': 'Answer',
    'feed': 'Feed',
    'explore': 'Explore',
    'chats': 'Chats',
    'alerts': 'Alerts',
    'profile': 'Profile',
    'noPosts': 'No posts yet',
    'like': 'Like',
    'comments': 'Comments',
    'comment': 'Comment',
    'writeComment': 'Write a comment…',
    'send': 'Send',
    'newPost': 'New post',
    'whatsUp': 'What is on your mind?',
    'publish': 'Publish',
    'cancel': 'Cancel',
    'logout': 'Sign out',
    'language': 'Language',
    'arabic': 'العربية',
    'english': 'English',
    'follow': 'Follow',
    'following': 'Following',
    'posts': 'Posts',
    'followers': 'Followers',
    'followingCount': 'Following',
    'markAllRead': 'Mark all read',
    'noAlerts': 'No notifications',
    'noChats': 'No chats yet',
    'messageHint': 'Write a message…',
    'retry': 'Retry',
    'loading': 'Loading…',
    'error': 'Something went wrong',
    'signedOut': 'Signed out',
    'now': 'now',
    'minute': 'm',
    'hour': 'h',
    'day': 'd',
    'edited': 'edited',
    'settings': 'Settings',
    'darkMode': 'Dark mode',
    'emptyBio': 'No bio',
    'you': 'you',
    'noResults': 'Nothing found',
  };
}

/// "3 د" / "3m" style relative time.
String timeAgo(T t, DateTime? at) {
  if (at == null) return '';
  final diff = DateTime.now().difference(at.toLocal());
  if (diff.inSeconds < 60) return t('now');
  if (diff.inMinutes < 60) return '${diff.inMinutes}${t('minute')}';
  if (diff.inHours < 24) return '${diff.inHours}${t('hour')}';
  return '${diff.inDays}${t('day')}';
}

/// Wraps an LTR run (an @handle) so it keeps its order inside an Arabic line.
String ltr(String value) => '\u2066$value\u2069';
