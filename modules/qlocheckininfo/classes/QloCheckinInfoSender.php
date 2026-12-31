<?php
/**
 * Finds the room bookings that are due a check-in information email, sends it and keeps a log.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Sends the check-in information emails of the qlocheckininfo module.
 */
class QloCheckinInfoSender
{
    /** The email was handed to the mail system */
    const STATUS_SENT = 1;

    /** The mail system refused the email; it is tried again on the next run */
    const STATUS_FAILED = 2;

    /** Nothing was sent because information is missing (door code, message, email address) */
    const STATUS_SKIPPED = 3;

    /** Number of automatic tries for one booking before giving up */
    const MAX_ATTEMPTS = 5;

    /** Name of the email template in the mails folder of the module */
    const MAIL_TEMPLATE = 'checkin_info';

    /** @var Module */
    protected $module;

    /**
     * @param Module $module The qlocheckininfo module, used for its path and translations
     */
    public function __construct(Module $module)
    {
        $this->module = $module;
    }

    /**
     * Translate a text of this class.
     *
     * @param string $text
     * @return string
     */
    protected function l($text)
    {
        return $this->module->l($text, 'QloCheckinInfoSender');
    }

    /**
     * Create the log table. One row per room booking.
     *
     * @return bool
     */
    public static function createTable()
    {
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'qci_message_log` (
                `id_qci_message_log` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `id_htl_booking` int(10) unsigned NOT NULL,
                `id_order` int(10) unsigned NOT NULL,
                `email` varchar(255) NOT NULL DEFAULT \'\',
                `status` tinyint(1) unsigned NOT NULL,
                `attempts` int(10) unsigned NOT NULL DEFAULT 0,
                `note` varchar(255) NOT NULL DEFAULT \'\',
                `date_add` datetime NOT NULL,
                `date_upd` datetime NOT NULL,
                PRIMARY KEY (`id_qci_message_log`),
                UNIQUE KEY `id_htl_booking` (`id_htl_booking`)
            ) ENGINE='._MYSQL_ENGINE_.' DEFAULT CHARSET=utf8'
        );
    }

    /**
     * Number of days before check-in the email is sent.
     *
     * @return int
     */
    public static function getDaysBefore()
    {
        return max(0, (int) Configuration::get('QLOCHECKININFO_DAYS_BEFORE'));
    }

    /**
     * Sign name and door code of every room, as saved on the settings page.
     *
     * @return array id_room => array('name' => string, 'code' => string)
     */
    public static function getRoomSettings()
    {
        $rooms = json_decode((string) Configuration::get('QLOCHECKININFO_ROOMS'), true);

        return is_array($rooms) ? $rooms : array();
    }

    /**
     * Send the email for every booking that is due. Called by the cron task.
     *
     * @return array Counts: 'sent', 'failed', 'skipped'
     */
    public function sendDue()
    {
        $counts = array('sent' => 0, 'failed' => 0, 'skipped' => 0);
        if (!Configuration::get('QLOCHECKININFO_ACTIVE')) {
            return $counts;
        }

        foreach ($this->getDueBookings() as $booking) {
            $result = $this->send($booking);
            if ($result['status'] == self::STATUS_SENT) {
                $counts['sent']++;
            } elseif ($result['status'] == self::STATUS_FAILED) {
                $counts['failed']++;
            } else {
                $counts['skipped']++;
            }
        }

        return $counts;
    }

    /**
     * Send the email of one room booking now, whatever its date and even if it was sent before.
     * Used by the button on the order page.
     *
     * @param int $idHtlBooking Id of the htl_booking_detail row
     * @return array|false Result of send(), false when the booking does not exist
     */
    public function sendNow($idHtlBooking)
    {
        $rows = $this->getBookings('bd.`id` = '.(int) $idHtlBooking);
        if (!$rows) {
            return false;
        }

        return $this->send($rows[0]);
    }

    /**
     * Room bookings of one order with what was sent for each, for the order page.
     *
     * @param int $idOrder
     * @return array
     */
    public function getOrderBookings($idOrder)
    {
        return $this->getBookings('bd.`id_order` = '.(int) $idOrder);
    }

    /**
     * Latest log rows, newest first.
     *
     * @param int $limit
     * @return array
     */
    public static function getRecentLog($limit = 30)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT l.*, bd.`room_num`, bd.`date_from`, o.`reference`
            FROM `'._DB_PREFIX_.'qci_message_log` l
            LEFT JOIN `'._DB_PREFIX_.'htl_booking_detail` bd ON (bd.`id` = l.`id_htl_booking`)
            LEFT JOIN `'._DB_PREFIX_.'orders` o ON (o.`id_order` = l.`id_order`)
            ORDER BY l.`date_upd` DESC
            LIMIT '.(int) $limit
        );

        return $rows ? $rows : array();
    }

    /**
     * Bookings that are due: confirmed order, room still to be checked in, arrival between today
     * and the configured number of days from now, and no email sent yet. A booking that was skipped is looked at again on every run, so it goes
     * out once the missing information is filled in.
     *
     * @return array
     */
    public function getDueBookings()
    {
        $today = date('Y-m-d');
        $lastDay = date('Y-m-d', strtotime('+'.self::getDaysBefore().' days'));

        return $this->getBookings(
            'o.`valid` = 1
            AND bd.`is_back_order` = 0
            AND bd.`id_status` = '.(int) HotelBookingDetail::STATUS_ASSIGNED.'
            AND bd.`id` NOT IN ('.OrderReturn::getRefundedBookingIdsSubquery().')
            AND bd.`date_from` >= \''.pSQL($today).' 00:00:00\'
            AND bd.`date_from` <= \''.pSQL($lastDay).' 23:59:59\'
            AND (
                l.`id_qci_message_log` IS NULL
                OR l.`status` = '.(int) self::STATUS_SKIPPED.'
                OR (l.`status` = '.(int) self::STATUS_FAILED.' AND l.`attempts` < '.(int) self::MAX_ATTEMPTS.')
            )'
        );
    }

    /**
     * Read room bookings with the order, the guest and the log row of each.
     *
     * @param string $where SQL condition, built by this class only
     * @return array
     */
    protected function getBookings($where)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT bd.`id` AS `id_htl_booking`, bd.`id_order`, bd.`id_room`, bd.`id_status`, bd.`is_back_order`,
                bd.`room_num`, bd.`room_type_name`, bd.`hotel_name`, bd.`date_from`, bd.`date_to`,
                o.`reference`, o.`id_lang`, o.`id_shop`, o.`valid`,
                c.`firstname`, c.`lastname`, c.`email`,
                g.`firstname` AS `guest_firstname`, g.`lastname` AS `guest_lastname`, g.`email` AS `guest_email`,
                l.`status` AS `log_status`, l.`attempts` AS `log_attempts`, l.`note` AS `log_note`,
                l.`date_upd` AS `log_date`, l.`email` AS `log_email`
            FROM `'._DB_PREFIX_.'htl_booking_detail` bd
            INNER JOIN `'._DB_PREFIX_.'orders` o ON (o.`id_order` = bd.`id_order`)
            LEFT JOIN `'._DB_PREFIX_.'customer` c ON (c.`id_customer` = o.`id_customer`)
            LEFT JOIN `'._DB_PREFIX_.'order_customer_guest_detail` g ON (g.`id_order_customer_guest_detail` = (
                SELECT MIN(g2.`id_order_customer_guest_detail`)
                FROM `'._DB_PREFIX_.'order_customer_guest_detail` g2
                WHERE g2.`id_order` = bd.`id_order`
            ))
            LEFT JOIN `'._DB_PREFIX_.'qci_message_log` l ON (l.`id_htl_booking` = bd.`id`)
            WHERE '.$where.'
            ORDER BY bd.`date_from` ASC, bd.`id` ASC'
        );

        return $rows ? $rows : array();
    }

    /**
     * Build and send the email of one room booking, and log the outcome.
     *
     * @param array $booking Row of getBookings()
     * @return array 'status' => one of the STATUS_ constants, 'note' => explanation, 'email' => recipient
     */
    public function send(array $booking)
    {
        $email = $booking['guest_email'] ? $booking['guest_email'] : $booking['email'];
        $content = $this->buildContent($booking);

        if ($content['error']) {
            $result = array('status' => self::STATUS_SKIPPED, 'note' => $content['error']);
        } elseif (!Validate::isEmail($email)) {
            $result = array('status' => self::STATUS_SKIPPED, 'note' => $this->l('The guest has no valid email address'));
        } else {
            $sent = $this->mail(
                $content,
                $email,
                trim($content['first_name'].' '.$content['last_name']),
                (int) $booking['id_shop']
            );
            $result = $sent
                ? array('status' => self::STATUS_SENT, 'note' => '')
                : array('status' => self::STATUS_FAILED, 'note' => $this->l('The mail system did not accept the email'));
        }
        $result['email'] = (string) $email;

        $this->log($booking, $result);

        return $result;
    }

    /**
     * Send a test email with sample guest and dates, for one room. Nothing is logged.
     *
     * @param int $idRoom Room whose sign name and door code are used
     * @param string $roomNum Room name used when the room has no sign name
     * @param string $email Where to send the test
     * @param int $idLang Language of the message
     * @return array 'sent' => bool, 'error' => string
     */
    public function sendTest($idRoom, $roomNum, $email, $idLang)
    {
        $context = Context::getContext();
        $content = $this->buildContent(array(
            'id_room' => (int) $idRoom,
            'room_num' => $roomNum,
            'room_type_name' => $roomNum,
            'hotel_name' => Configuration::get('PS_SHOP_NAME'),
            'date_from' => date('Y-m-d', strtotime('+'.self::getDaysBefore().' days')),
            'date_to' => date('Y-m-d', strtotime('+'.(self::getDaysBefore() + 3).' days')),
            'reference' => 'TESTORDER',
            'id_lang' => (int) $idLang,
            'firstname' => 'Maria',
            'lastname' => 'Test',
            'guest_firstname' => '',
            'guest_lastname' => '',
        ));
        if ($content['error']) {
            return array('sent' => false, 'error' => $content['error']);
        }
        $content['subject'] = '[TEST] '.$content['subject'];
        $sent = $this->mail($content, $email, 'Maria Test', (int) $context->shop->id, false);

        return array('sent' => (bool) $sent, 'error' => $sent ? '' : $this->l('The mail system did not accept the email'));
    }

    /**
     * Fill the subject and the message of one room booking.
     *
     * @param array $booking Row of getBookings()
     * @return array 'error' (empty when the message can be sent), 'subject', 'text', 'id_lang',
     *               'first_name', 'last_name'
     */
    public function buildContent(array $booking)
    {
        $idLang = $this->getMailLanguage((int) $booking['id_lang']);
        $idDefaultLang = (int) Configuration::get('PS_LANG_DEFAULT');

        $subject = trim((string) Configuration::get('QLOCHECKININFO_SUBJECT', $idLang));
        $message = trim((string) Configuration::get('QLOCHECKININFO_MESSAGE', $idLang));
        if ($message === '' || $subject === '') {
            // no text in the language of the guest: use the default language for both parts
            $idLang = $this->getMailLanguage($idDefaultLang);
            $subject = trim((string) Configuration::get('QLOCHECKININFO_SUBJECT', $idLang));
            $message = trim((string) Configuration::get('QLOCHECKININFO_MESSAGE', $idLang));
        }

        $content = array(
            'error' => '',
            'subject' => '',
            'text' => '',
            'id_lang' => $idLang,
            'first_name' => $booking['guest_firstname'] ? $booking['guest_firstname'] : $booking['firstname'],
            'last_name' => $booking['guest_firstname'] ? $booking['guest_lastname'] : $booking['lastname'],
        );
        if ($message === '' || $subject === '') {
            $content['error'] = $this->l('The subject or the message is empty on the settings page');

            return $content;
        }

        $rooms = self::getRoomSettings();
        $room = isset($rooms[(int) $booking['id_room']]) ? $rooms[(int) $booking['id_room']] : array();
        $doorCode = isset($room['code']) ? trim((string) $room['code']) : '';
        $roomName = isset($room['name']) ? trim((string) $room['name']) : '';
        if ($doorCode === '' && QloCheckinInfoMessage::uses($message, '{door_code}')) {
            $content['error'] = sprintf($this->l('No door code is saved for room %s'), $booking['room_num']);

            return $content;
        }

        $iso = Language::getIsoById($idLang);
        $values = array(
            '{guest_first_name}' => $content['first_name'],
            '{guest_last_name}' => $content['last_name'],
            '{room_name}' => $roomName !== '' ? $roomName : $booking['room_num'],
            '{door_code}' => $doorCode,
            '{check_in_date}' => QloCheckinInfoMessage::formatDate($booking['date_from'], $iso),
            '{check_out_date}' => QloCheckinInfoMessage::formatDate($booking['date_to'], $iso),
            '{room_type}' => $booking['room_type_name'],
            '{hotel_name}' => $booking['hotel_name'],
            '{order_reference}' => $booking['reference'],
        );
        $content['subject'] = trim(preg_replace('/\s+/u', ' ', QloCheckinInfoMessage::fill($subject, $values)));
        $content['text'] = QloCheckinInfoMessage::fill($message, $values);

        return $content;
    }

    /**
     * Language to send in: the one asked for when the module has an email template for it,
     * otherwise the default language of the shop.
     *
     * @param int $idLang
     * @return int
     */
    protected function getMailLanguage($idLang)
    {
        $iso = Language::getIsoById((int) $idLang);
        if ($iso
            && file_exists($this->getMailDir().$iso.'/'.self::MAIL_TEMPLATE.'.html')
            && file_exists(_PS_MAIL_DIR_.$iso.'/lang.php')
        ) {
            return (int) $idLang;
        }

        return (int) Configuration::get('PS_LANG_DEFAULT');
    }

    /**
     * Folder of the email templates of the module.
     *
     * @return string
     */
    protected function getMailDir()
    {
        return _PS_MODULE_DIR_.$this->module->name.'/mails/';
    }

    /**
     * Hand one email to the mail system of the shop.
     *
     * @param array $content Result of buildContent()
     * @param string $email
     * @param string $name
     * @param int $idShop
     * @param bool $copyToHotel Also send the copy configured on the settings page
     * @return bool
     */
    protected function mail(array $content, $email, $name, $idShop, $copyToHotel = true)
    {
        $bcc = trim((string) Configuration::get('QLOCHECKININFO_BCC'));
        if (!$copyToHotel || !Validate::isEmail($bcc)) {
            $bcc = null;
        }

        try {
            return (bool) Mail::Send(
                (int) $content['id_lang'],
                self::MAIL_TEMPLATE,
                $content['subject'],
                array(
                    '{message_html}' => QloCheckinInfoMessage::protectForMail(
                        QloCheckinInfoMessage::toHtml($content['text'])
                    ),
                    '{message_txt}' => QloCheckinInfoMessage::protectForMail($content['text']),
                ),
                $email,
                $name,
                null,
                null,
                null,
                null,
                $this->getMailDir(),
                false,
                (int) $idShop,
                $bcc
            );
        } catch (Exception $e) {
            PrestaShopLogger::addLog('qlocheckininfo: '.$e->getMessage(), 3);

            return false;
        }
    }

    /**
     * Save the outcome for one room booking: one row per booking, updated on every try.
     *
     * @param array $booking Row of getBookings()
     * @param array $result Result of send()
     * @return bool
     */
    protected function log(array $booking, array $result)
    {
        $now = date('Y-m-d H:i:s');

        return Db::getInstance()->execute(
            'INSERT INTO `'._DB_PREFIX_.'qci_message_log`
                (`id_htl_booking`, `id_order`, `email`, `status`, `attempts`, `note`, `date_add`, `date_upd`)
            VALUES ('
                .(int) $booking['id_htl_booking'].', '
                .(int) $booking['id_order'].', \''
                .pSQL($result['email']).'\', '
                .(int) $result['status'].', 1, \''
                .pSQL($result['note']).'\', \''
                .pSQL($now).'\', \''.pSQL($now).'\')
            ON DUPLICATE KEY UPDATE
                `email` = VALUES(`email`), `status` = VALUES(`status`), `attempts` = `attempts` + 1,
                `note` = VALUES(`note`), `date_upd` = VALUES(`date_upd`)'
        );
    }
}
