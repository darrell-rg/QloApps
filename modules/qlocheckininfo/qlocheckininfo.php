<?php
/**
 * Check-in Info Emails: sends each guest, a set number of days before arrival, an email with the
 * check-in information of the room they booked (name on the door, door code, how to get there).
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__).'/classes/QloCheckinInfoMessage.php';
require_once dirname(__FILE__).'/classes/QloCheckinInfoSender.php';

/**
 * Module that emails room-specific check-in information before arrival.
 */
class QloCheckinInfo extends Module
{
    /** Days before check-in used when the module is installed */
    const DEFAULT_DAYS_BEFORE = 7;

    public function __construct()
    {
        $this->name = 'qlocheckininfo';
        $this->tab = 'emailing';
        $this->version = '1.0.0';
        $this->author = 'Refugio del Sol';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->dependencies = array('hotelreservationsystem');

        parent::__construct();

        $this->displayName = $this->l('Check-in Info Emails');
        $this->description = $this->l('Emails each guest the check-in information of their room, with its door code, a set number of days before arrival.');
    }

    /**
     * Install the module: log table, default settings and the order page hook.
     * Sending starts switched off, so nothing goes out before the message is written.
     *
     * @return bool
     */
    public function install()
    {
        if (!parent::install()
            || !QloCheckinInfoSender::createTable()
            || !$this->registerHook('displayAdminOrder')
        ) {
            return false;
        }

        $subject = array();
        $message = array();
        foreach (Language::getLanguages(false) as $lang) {
            $subject[$lang['id_lang']] = 'Your check-in information for {hotel_name}';
            $message[$lang['id_lang']] = "Hola {guest_first_name},\n\n"
                ."We are looking forward to your arrival on {check_in_date}.\n\n"
                ."Your room is {room_name}. The door code is {door_code}.\n\n"
                ."Check-out is on {check_out_date}.\n\n"
                .'See you soon!';
        }

        return Configuration::updateValue('QLOCHECKININFO_ACTIVE', 0)
            && Configuration::updateValue('QLOCHECKININFO_DAYS_BEFORE', self::DEFAULT_DAYS_BEFORE)
            && Configuration::updateValue('QLOCHECKININFO_BCC', '')
            && Configuration::updateValue('QLOCHECKININFO_ROOMS', '{}')
            && Configuration::updateValue('QLOCHECKININFO_SUBJECT', $subject)
            && Configuration::updateValue('QLOCHECKININFO_MESSAGE', $message);
    }

    /**
     * Uninstall the module and delete its settings, door codes included. The log table is kept,
     * so a later reinstall does not email guests a second time.
     *
     * @return bool
     */
    public function uninstall()
    {
        foreach (array('ACTIVE', 'DAYS_BEFORE', 'BCC', 'ROOMS', 'SUBJECT', 'MESSAGE') as $key) {
            Configuration::deleteByName('QLOCHECKININFO_'.$key);
        }

        return parent::uninstall();
    }

    /**
     * Task for the Cron Task Manager module (qlocrontaskmanager): look every hour for bookings
     * that are due an email. The schedule can be changed on the Cron Task Manager page.
     *
     * @return array
     */
    public function hookRegisterCronTasks()
    {
        return array(
            array(
                'name' => 'send_checkin_info',
                'description' => $this->l('Send check-in information emails to guests arriving soon.'),
                'cron' => '0 * * * *',
                'callback' => 'cronSendCheckinInfo',
            ),
        );
    }

    /**
     * Cron task: send the emails that are due.
     *
     * @return void
     */
    public function cronSendCheckinInfo()
    {
        $sender = new QloCheckinInfoSender($this);
        $sender->sendDue();
    }

    /**
     * Order page of the back office: what was sent for each room of the order, with a button
     * to send the email now.
     *
     * @param array $params Contains id_order
     * @return string
     */
    public function hookDisplayAdminOrder($params)
    {
        $idOrder = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        $sender = new QloCheckinInfoSender($this);
        $bookings = $sender->getOrderBookings($idOrder);
        if (!$bookings) {
            return '';
        }

        $daysBefore = QloCheckinInfoSender::getDaysBefore();
        $today = date('Y-m-d');
        foreach ($bookings as &$booking) {
            $arrival = Tools::substr($booking['date_from'], 0, 10);
            $plannedDate = date('Y-m-d', strtotime($arrival.' -'.$daysBefore.' days'));
            $booking['dates_label'] = Tools::displayDate($arrival).' - '
                .Tools::displayDate(Tools::substr($booking['date_to'], 0, 10));
            $booking['planned_label'] = $plannedDate > $today ? Tools::displayDate($plannedDate) : '';
            $booking['log_date_label'] = $booking['log_date'] ? Tools::displayDate($booking['log_date'], null, true) : '';
            $booking['is_automatic'] = $booking['valid']
                && !$booking['is_back_order']
                && $booking['id_status'] == HotelBookingDetail::STATUS_ASSIGNED
                && $arrival >= $today;
        }
        unset($booking);

        $this->context->smarty->assign(array(
            'qci_bookings' => $bookings,
            'qci_active' => (bool) Configuration::get('QLOCHECKININFO_ACTIVE'),
            'qci_id_order' => $idOrder,
            'qci_action' => $this->getConfigureUrl(),
            'qci_result' => (int) Tools::getValue('qci_result'),
            'qci_status_sent' => QloCheckinInfoSender::STATUS_SENT,
            'qci_status_failed' => QloCheckinInfoSender::STATUS_FAILED,
            'qci_status_skipped' => QloCheckinInfoSender::STATUS_SKIPPED,
        ));

        return $this->display(__FILE__, 'views/templates/hook/admin-order.tpl');
    }

    /**
     * Settings page of the module.
     *
     * @return string
     */
    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('qciSendNow')) {
            $this->processSendNow();
        } elseif (Tools::isSubmit('submitQciSettings')) {
            $errors = $this->saveSettings();
            $output .= $errors
                ? $this->displayError(implode('<br />', $errors))
                : $this->displayConfirmation($this->l('Settings saved.'));
        } elseif (Tools::isSubmit('submitQciTest')) {
            $output .= $this->processTest();
        }

        if (!Module::isEnabled('qlocrontaskmanager')) {
            $output .= $this->displayWarning(
                $this->l('The Cron Task Manager module is not active, so emails are not sent automatically. They can still be sent from the order page.')
            );
        }

        $this->context->smarty->assign(array(
            'qci_log' => QloCheckinInfoSender::getRecentLog(),
            'qci_status_sent' => QloCheckinInfoSender::STATUS_SENT,
            'qci_status_failed' => QloCheckinInfoSender::STATUS_FAILED,
            'qci_order_link' => $this->context->link->getAdminLink('AdminOrders').'&vieworder&id_order=',
        ));

        return $output.$this->renderForm().$this->display(__FILE__, 'views/templates/admin/log.tpl');
    }

    /**
     * Address of the settings page, with its security token.
     *
     * @return string
     */
    protected function getConfigureUrl()
    {
        return $this->context->link->getAdminLink('AdminModules', true)
            .'&configure='.$this->name.'&tab_module='.$this->tab.'&module_name='.$this->name;
    }

    /**
     * Rooms of every hotel, for the settings page.
     *
     * @return array Rows with id, room_num and room_type
     */
    protected function getRooms()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT ri.`id`, ri.`room_num`, pl.`name` AS `room_type`
            FROM `'._DB_PREFIX_.'htl_room_information` ri
            LEFT JOIN `'._DB_PREFIX_.'product_lang` pl
                ON (pl.`id_product` = ri.`id_product`
                AND pl.`id_lang` = '.(int) $this->context->language->id.'
                AND pl.`id_shop` = '.(int) $this->context->shop->id.')
            ORDER BY ri.`id_hotel` ASC, ri.`room_num` ASC'
        );

        return $rows ? $rows : array();
    }

    /**
     * Button of the order page: send the email of one room booking now, then go back to the order.
     *
     * @return void
     */
    protected function processSendNow()
    {
        $idOrder = (int) Tools::getValue('id_order');
        $sender = new QloCheckinInfoSender($this);
        $result = $sender->sendNow((int) Tools::getValue('id_htl_booking'));

        Tools::redirectAdmin(
            $this->context->link->getAdminLink('AdminOrders').'&vieworder&id_order='.$idOrder
            .'&qci_result='.($result ? (int) $result['status'] : QloCheckinInfoSender::STATUS_SKIPPED)
        );
    }

    /**
     * Send the test email asked for on the settings page.
     *
     * @return string Message to show
     */
    protected function processTest()
    {
        $email = trim((string) Tools::getValue('QCI_TEST_EMAIL'));
        if (!Validate::isEmail($email)) {
            return $this->displayError($this->l('Enter a valid email address for the test.'));
        }

        $idRoom = (int) Tools::getValue('QCI_TEST_ROOM');
        $roomNum = '';
        foreach ($this->getRooms() as $room) {
            if ((int) $room['id'] == $idRoom) {
                $roomNum = $room['room_num'];
            }
        }

        $sender = new QloCheckinInfoSender($this);
        $result = $sender->sendTest($idRoom, $roomNum, $email, (int) $this->context->language->id);
        if (!$result['sent']) {
            return $this->displayError($this->l('The test email was not sent:').' '.Tools::safeOutput($result['error']));
        }

        return $this->displayConfirmation(
            sprintf($this->l('Test email handed to the mail system for %s.'), Tools::safeOutput($email))
        );
    }

    /**
     * Check and save the settings form.
     *
     * @return string[] Errors, empty when everything was saved
     */
    protected function saveSettings()
    {
        $errors = array();
        $idDefaultLang = (int) Configuration::get('PS_LANG_DEFAULT');

        $daysBefore = trim((string) Tools::getValue('QLOCHECKININFO_DAYS_BEFORE'));
        if (!Validate::isUnsignedInt($daysBefore) || (int) $daysBefore > 365) {
            $errors[] = $this->l('The number of days before check-in must be a whole number from 0 to 365.');
        }

        $bcc = trim((string) Tools::getValue('QLOCHECKININFO_BCC'));
        if ($bcc !== '' && !Validate::isEmail($bcc)) {
            $errors[] = $this->l('The address for the copy is not a valid email address.');
        }

        $subject = array();
        $message = array();
        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $subject[$idLang] = trim((string) Tools::getValue('QLOCHECKININFO_SUBJECT_'.$idLang));
            $message[$idLang] = trim((string) Tools::getValue('QLOCHECKININFO_MESSAGE_'.$idLang));
            if ($subject[$idLang] !== '' && !Validate::isMailSubject($subject[$idLang])) {
                $errors[] = sprintf($this->l('The subject is not valid (%s).'), $lang['iso_code']);
            }
        }
        if ($subject[$idDefaultLang] === '' || $message[$idDefaultLang] === '') {
            $errors[] = $this->l('The subject and the message are required in the default language.');
        }

        $rooms = array();
        foreach ($this->getRooms() as $room) {
            $idRoom = (int) $room['id'];
            $name = trim((string) Tools::getValue('QCI_ROOM_NAME_'.$idRoom));
            $code = trim((string) Tools::getValue('QCI_ROOM_CODE_'.$idRoom));
            if (!Validate::isGenericName($name) || !Validate::isGenericName($code)) {
                $errors[] = sprintf(
                    $this->l('The name or the door code of room %s contains characters that are not allowed.'),
                    $room['room_num']
                );
            }
            $rooms[$idRoom] = array('name' => $name, 'code' => $code);
        }

        if ($errors) {
            return $errors;
        }

        Configuration::updateValue('QLOCHECKININFO_ACTIVE', (int) Tools::getValue('QLOCHECKININFO_ACTIVE'));
        Configuration::updateValue('QLOCHECKININFO_DAYS_BEFORE', (int) $daysBefore);
        Configuration::updateValue('QLOCHECKININFO_BCC', $bcc);
        Configuration::updateValue('QLOCHECKININFO_SUBJECT', $subject);
        Configuration::updateValue('QLOCHECKININFO_MESSAGE', $message);
        Configuration::updateValue('QLOCHECKININFO_ROOMS', json_encode($rooms, JSON_UNESCAPED_UNICODE));

        return array();
    }

    /**
     * Build the settings form: general settings, one name and door code per room, test email.
     *
     * @return string
     */
    protected function renderForm()
    {
        $rooms = $this->getRooms();
        $roomSettings = QloCheckinInfoSender::getRoomSettings();

        $settingsForm = array('form' => array(
            'legend' => array('title' => $this->l('Check-in information email'), 'icon' => 'icon-envelope'),
            'input' => array(
                array(
                    'type' => 'switch',
                    'label' => $this->l('Send automatically'),
                    'name' => 'QLOCHECKININFO_ACTIVE',
                    'is_bool' => true,
                    'desc' => $this->l('When off, nothing is sent by itself; the button on the order page still works.'),
                    'values' => array(
                        array('id' => 'qci_active_on', 'value' => 1, 'label' => $this->l('Yes')),
                        array('id' => 'qci_active_off', 'value' => 0, 'label' => $this->l('No')),
                    ),
                ),
                array(
                    'type' => 'text',
                    'label' => $this->l('Days before check-in'),
                    'name' => 'QLOCHECKININFO_DAYS_BEFORE',
                    'class' => 'fixed-width-sm',
                    'suffix' => $this->l('days'),
                    'required' => true,
                    'desc' => $this->l('The email goes out this many days before arrival. A booking made later than that gets it within the hour.'),
                ),
                array(
                    'type' => 'text',
                    'label' => $this->l('Send a copy to'),
                    'name' => 'QLOCHECKININFO_BCC',
                    'class' => 'fixed-width-xxl',
                    'desc' => $this->l('Optional. This address receives a hidden copy of every email.'),
                ),
                array(
                    'type' => 'text',
                    'label' => $this->l('Subject'),
                    'name' => 'QLOCHECKININFO_SUBJECT',
                    'lang' => true,
                    'required' => true,
                ),
                array(
                    'type' => 'textarea',
                    'label' => $this->l('Message'),
                    'name' => 'QLOCHECKININFO_MESSAGE',
                    'lang' => true,
                    'required' => true,
                    'rows' => 28,
                    'desc' => $this->l('Plain text; line breaks are kept and web addresses become links. A language left empty uses the default language. Placeholders:')
                        .' '.implode(' ', QloCheckinInfoMessage::getPlaceholders()),
                ),
            ),
            'submit' => array('title' => $this->l('Save'), 'name' => 'submitQciSettings'),
        ));

        $roomInputs = array();
        $roomOptions = array();
        foreach ($rooms as $room) {
            $idRoom = (int) $room['id'];
            $roomInputs[] = array(
                'type' => 'text',
                'label' => sprintf($this->l('%s: name on the sign'), $room['room_num']),
                'name' => 'QCI_ROOM_NAME_'.$idRoom,
                'class' => 'fixed-width-xxl',
                'desc' => $room['room_type'] ? sprintf($this->l('Room type: %s'), $room['room_type']) : null,
            );
            $roomInputs[] = array(
                'type' => 'text',
                'label' => sprintf($this->l('%s: door code'), $room['room_num']),
                'name' => 'QCI_ROOM_CODE_'.$idRoom,
                'class' => 'fixed-width-lg',
            );
            $roomOptions[] = array('id' => $idRoom, 'name' => $room['room_num']);
        }
        $roomsForm = array('form' => array(
            'legend' => array('title' => $this->l('Rooms'), 'icon' => 'icon-key'),
            'description' => $this->l('These fill the {room_name} and {door_code} placeholders. A guest whose room has no door code gets no email until the code is saved.'),
            'input' => $roomInputs,
            'submit' => array('title' => $this->l('Save'), 'name' => 'submitQciSettings'),
        ));

        $testForm = array('form' => array(
            'legend' => array('title' => $this->l('Send a test email'), 'icon' => 'icon-send'),
            'description' => $this->l('Uses the saved settings with a sample guest and sample dates. Save your changes first.'),
            'input' => array(
                array(
                    'type' => 'text',
                    'label' => $this->l('Send the test to'),
                    'name' => 'QCI_TEST_EMAIL',
                    'class' => 'fixed-width-xxl',
                ),
                array(
                    'type' => 'select',
                    'label' => $this->l('Room'),
                    'name' => 'QCI_TEST_ROOM',
                    'options' => array('query' => $roomOptions, 'id' => 'id', 'name' => 'name'),
                ),
            ),
            'submit' => array(
                'title' => $this->l('Send test'),
                'name' => 'submitQciTest',
                'icon' => 'process-icon-envelope',
            ),
        ));

        $values = array(
            'QLOCHECKININFO_ACTIVE' => (int) Tools::getValue(
                'QLOCHECKININFO_ACTIVE',
                Configuration::get('QLOCHECKININFO_ACTIVE')
            ),
            'QLOCHECKININFO_DAYS_BEFORE' => Tools::getValue(
                'QLOCHECKININFO_DAYS_BEFORE',
                Configuration::get('QLOCHECKININFO_DAYS_BEFORE')
            ),
            'QLOCHECKININFO_BCC' => Tools::getValue('QLOCHECKININFO_BCC', Configuration::get('QLOCHECKININFO_BCC')),
            'QCI_TEST_EMAIL' => Tools::getValue('QCI_TEST_EMAIL', $this->context->employee->email),
            'QCI_TEST_ROOM' => (int) Tools::getValue('QCI_TEST_ROOM'),
        );
        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $values['QLOCHECKININFO_SUBJECT'][$idLang] = Tools::getValue(
                'QLOCHECKININFO_SUBJECT_'.$idLang,
                Configuration::get('QLOCHECKININFO_SUBJECT', $idLang)
            );
            $values['QLOCHECKININFO_MESSAGE'][$idLang] = Tools::getValue(
                'QLOCHECKININFO_MESSAGE_'.$idLang,
                Configuration::get('QLOCHECKININFO_MESSAGE', $idLang)
            );
        }
        foreach ($rooms as $room) {
            $idRoom = (int) $room['id'];
            $saved = isset($roomSettings[$idRoom]) ? $roomSettings[$idRoom] : array('name' => '', 'code' => '');
            $values['QCI_ROOM_NAME_'.$idRoom] = Tools::getValue('QCI_ROOM_NAME_'.$idRoom, $saved['name']);
            $values['QCI_ROOM_CODE_'.$idRoom] = Tools::getValue('QCI_ROOM_CODE_'.$idRoom, $saved['code']);
        }

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->identifier = $this->identifier;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex.'&configure='.$this->name
            .'&tab_module='.$this->tab.'&module_name='.$this->name;
        $helper->show_toolbar = false;
        $helper->submit_action = '';
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->tpl_vars = array(
            'fields_value' => $values,
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => (int) $this->context->language->id,
        );

        return $helper->generateForm(array($settingsForm, $roomsForm, $testForm));
    }
}
