<?php
/** Kaleta unit tests 7086: 4.1.7 – which value of an enquiry becomes a tel: link, and the links on the enquiry. */
declare(strict_types=1);

check('4.1.7: a phone number in an enquiry becomes a tel: link – a date, a bank account, a company number and a text do not', array_map(Kaleta\Admin\Modules\Enquiries::phoneLink(...), [
    '+420 777 100 108', '777 100 108', ' (0711) 123-4567 ', '00420777100108', '+45 12 34 56',
    '12. 3. 2026', '1.3.2026 - 5.3.2026', '2026-12-20 14', '123456789/0800', '27082440', '760 01', '', 'call me at 777 100 108', "777 100 108\n777 100 109 1", '1234 5678 9012 3456',
]), ['+420777100108', '777100108', '07111234567', '00420777100108', '+45123456', '', '', '', '', '', '', '', '', '', '']);
