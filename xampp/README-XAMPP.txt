نصب فروشگاه گلبرگ روی XAMPP  (PrestaShop @PRESTASHOP@)
=====================================================

۱. XAMPP 8.2.12 نصب باشد (PHP 8.2).
۲. همین پوشه (@NAME@) را داخل پوشه‌ی htdocs بگذارید:
      C:\xampp\htdocs\@NAME@
۳. روی install-xampp.bat دوبار کلیک کنید. این فایل تنظیمات PHP را آماده می‌کند
   و می‌گوید کی Apache و MySQL را در XAMPP Control Panel روشن کنید.
۴. نصاب فارسی پرستاشاپ در مرورگر باز می‌شود. اگر باز نشد:
      http://localhost/@NAME@/
۵. فقط ایمیل و رمز مدیر را وارد کنید؛ بقیه از قبل پر شده است. رمز باید قوی باشد.
   اگر MySQL شما رمز دارد، آن را در مرحله‌ی پایگاه داده بنویسید.
   اگر نوشت MySQL server has gone away، در XAMPP Control Panel دوباره MySQL را
   Start کنید و همان مرحله را تکرار کنید.
۶. بعد از پایان نصب:
      فروشگاه:     http://localhost/@NAME@/
      پنل مدیریت:  http://localhost/@NAME@/panel/

از فایل‌های تنظیم قبلی (php.ini و در ویندوزهای تازه my.ini) یک نسخه با پسوند
before-golbarg نگه داشته می‌شود.

این نسخه برای کار روی کامپیوتر خودتان است، نه برای سایت واقعی.
راهنمای کامل: https://github.com/arshiaorouji123/prestashop-them
