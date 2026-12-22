نصب فروشگاه گلبرگ روی XAMPP
============================

۱. XAMPP با PHP 8.1 یا بالاتر نصب باشد (نسخه‌ی 8.2 پیشنهاد می‌شود).
۲. همین پوشه (golbarg) را داخل پوشه‌ی htdocs بگذارید:
      C:\xampp\htdocs\golbarg
۳. در XAMPP Control Panel فقط MySQL را Start کنید. اگر Apache روشن است، Stop کنید.
۴. روی install-xampp.bat دوبار کلیک کنید و به سؤال‌ها جواب بدهید
   (با زدن Enter مقدار پیش‌فرض انتخاب می‌شود). نصب چند دقیقه طول می‌کشد.
۵. رمز مدیر را که در پایان نمایش داده می‌شود یادداشت کنید. جای دیگری ذخیره نمی‌شود.
۶. Apache را Start کنید و باز کنید:
      فروشگاه:     http://localhost/golbarg/
      پنل مدیریت:  http://localhost/golbarg/panel/

این نصب‌کننده افزونه‌های لازم PHP (مثل intl و gd و zip) را در php.ini روشن می‌کند
و از فایل قبلی یک نسخه با نام php.ini.before-golbarg نگه می‌دارد.

این نسخه برای کار روی کامپیوتر خودتان است، نه برای سایت واقعی.
راهنمای کامل: https://github.com/arshiaorouji123/prestashop-them
