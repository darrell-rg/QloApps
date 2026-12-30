<?php
/**
 * Back office page of the Room Calendar module.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

/**
 * Read-only calendar of the rooms of one hotel: one row per room, one column per day.
 * Free nights can be selected to open the Book Now page for that room type and those dates.
 */
class AdminRoomCalendarController extends ModuleAdminController
{
    /** Number of days shown when none is chosen */
    const DEFAULT_DAYS = 30;

    /** Width of a day column, in pixels; the stylesheet uses the same value */
    const CELL_WIDTH = 64;

    /** Choices of the number of days to show */
    protected static $dayChoices = array(14, 30, 60);

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';

        parent::__construct();

        $this->toolbar_title = $this->l('Room Calendar');
    }

    /**
     * Add the calendar's stylesheet and script.
     */
    public function setMedia()
    {
        parent::setMedia();
        $this->addCSS(_MODULE_DIR_.$this->module->name.'/views/css/room-calendar.css');
        $this->addJS(_MODULE_DIR_.$this->module->name.'/views/js/room-calendar.js');
    }

    /**
     * No "add new" or other toolbar buttons: the page only shows data.
     */
    public function initPageHeaderToolbar()
    {
        parent::initPageHeaderToolbar();
        $this->page_header_toolbar_btn = array();
    }

    /**
     * Render the calendar.
     *
     * @return string HTML of the page
     */
    public function renderView()
    {
        $hotels = $this->getAccessibleHotels();
        $idHotel = (int) Tools::getValue('id_hotel');
        if (!isset($hotels[$idHotel])) {
            $idHotel = $hotels ? (int) key($hotels) : 0;
        }

        $today = date('Y-m-d');
        $dateFrom = Tools::getValue('cal_from');
        if (!$dateFrom || !Validate::isDateFormat($dateFrom) || !Validate::isDate($dateFrom)) {
            $dateFrom = $today;
        }
        $numDays = (int) Tools::getValue('cal_days');
        if (!in_array($numDays, self::$dayChoices)) {
            $numDays = self::DEFAULT_DAYS;
        }
        $dateTo = date('Y-m-d', strtotime($dateFrom.' +'.$numDays.' day'));

        $rooms = $idHotel ? $this->getRooms($idHotel) : array();
        $stays = array();
        if ($rooms) {
            $stays = array_merge(
                $this->getBookings($idHotel, $dateFrom, $dateTo),
                $this->getBlockedRanges($idHotel, $dateFrom, $dateTo)
            );
        }
        $days = QloRoomCalendarGrid::getDays($dateFrom, $numDays, $today);
        $rows = QloRoomCalendarGrid::build(array_keys($rooms), $stays, $dateFrom, $numDays, self::CELL_WIDTH);

        $baseUrl = $this->context->link->getAdminLink('AdminRoomCalendar')
            .'&id_hotel='.(int) $idHotel.'&cal_days='.(int) $numDays;
        $lastDay = date('Y-m-d', strtotime($dateTo.' -1 day'));
        $title = date('F Y', strtotime($dateFrom));
        if (date('Y-m', strtotime($dateFrom)) != date('Y-m', strtotime($lastDay))) {
            $title .= ' - '.date('F Y', strtotime($lastDay));
        }

        $this->context->smarty->assign(array(
            'cal_hotels' => $hotels,
            'cal_id_hotel' => $idHotel,
            'cal_from' => $dateFrom,
            'cal_days' => $numDays,
            'cal_day_choices' => self::$dayChoices,
            'cal_title' => $title,
            'cal_rooms' => $rooms,
            'cal_dates' => $days,
            'cal_rows' => $rows,
            'cal_prices' => $this->getNightlyPrices($rooms, $days),
            'cal_booked' => QloRoomCalendarGrid::countBookedRooms($rows, $numDays),
            'cal_track_width' => $numDays * self::CELL_WIDTH,
            'cal_token' => $this->token,
            'cal_url_prev' => $baseUrl.'&cal_from='.date('Y-m-d', strtotime($dateFrom.' -'.$numDays.' day')),
            'cal_url_next' => $baseUrl.'&cal_from='.$dateTo,
            'cal_url_today' => $baseUrl.'&cal_from='.$today,
            'cal_booking_url' => $this->context->link->getAdminLink('AdminHotelRoomsBooking'),
            'cal_order_url' => $this->context->link->getAdminLink('AdminOrders').'&vieworder&id_order=',
            'cal_status_checked_in' => HotelBookingDetail::STATUS_CHECKED_IN,
            'cal_status_checked_out' => HotelBookingDetail::STATUS_CHECKED_OUT,
            'cal_room_inactive' => HotelRoomInformation::STATUS_INACTIVE,
        ));

        return $this->context->smarty->fetch(
            dirname(__FILE__).'/../../views/templates/admin/room-calendar.tpl'
        );
    }

    /**
     * Get the hotels the logged in employee may see.
     *
     * @return array [id_hotel] => hotel name
     */
    protected function getAccessibleHotels()
    {
        $hotels = array();
        $accessed = HotelBranchInformation::getProfileAccessedHotels(
            (int) $this->context->employee->id_profile,
            1,
            0,
            (int) $this->context->language->id
        );
        if ($accessed) {
            foreach ($accessed as $hotel) {
                $hotels[(int) $hotel['id_hotel']] = $hotel['hotel_name'];
            }
        }

        return $hotels;
    }

    /**
     * Get the rooms of a hotel, in row order: by room type, then by room.
     *
     * @param int $idHotel
     * @return array [id_room] => room_num, id_status, id_product, room_type, image
     */
    protected function getRooms($idHotel)
    {
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT ri.`id`, ri.`room_num`, ri.`id_status`, ri.`id_product`,
                pl.`name` AS `room_type`, pl.`link_rewrite`
            FROM `'._DB_PREFIX_.'htl_room_information` ri
            LEFT JOIN `'._DB_PREFIX_.'product_lang` pl
                ON (pl.`id_product` = ri.`id_product`
                AND pl.`id_lang` = '.(int) $this->context->language->id.'
                AND pl.`id_shop` = '.(int) $this->context->shop->id.')
            WHERE ri.`id_hotel` = '.(int) $idHotel.'
            ORDER BY ri.`id_product`, ri.`id`'
        );

        $rooms = array();
        $images = array();
        if ($rows) {
            foreach ($rows as $row) {
                $idProduct = (int) $row['id_product'];
                if (!isset($images[$idProduct])) {
                    $images[$idProduct] = '';
                    $cover = Product::getCover($idProduct);
                    if ($cover && !empty($cover['id_image'])) {
                        $images[$idProduct] = $this->context->link->getImageLink(
                            $row['link_rewrite'],
                            $idProduct.'-'.(int) $cover['id_image'],
                            ImageType::getFormatedName('small')
                        );
                    }
                }
                $row['image'] = $images[$idProduct];
                $rooms[(int) $row['id']] = $row;
            }
        }

        return $rooms;
    }

    /**
     * Get the price of one night of every room type on every day, before tax.
     *
     * @param array $rooms result of getRooms()
     * @param array $days result of QloRoomCalendarGrid::getDays()
     * @return array [id_product][day index] => price as text, without decimals
     */
    protected function getNightlyPrices(array $rooms, array $days)
    {
        $prices = array();
        $sign = $this->context->currency->sign;
        foreach ($rooms as $room) {
            $idProduct = (int) $room['id_product'];
            if (isset($prices[$idProduct])) {
                continue;
            }
            $prices[$idProduct] = array();
            foreach ($days as $i => $day) {
                $price = HotelRoomTypeFeaturePricing::getRoomTypeFeaturePricesPerDay(
                    $idProduct,
                    $day['date'],
                    date('Y-m-d', strtotime($day['date'].' +1 day')),
                    false
                );
                $prices[$idProduct][$i] = $sign.number_format((float) Tools::ps_round($price, 0), 0, '.', ',');
            }
        }

        return $prices;
    }

    /**
     * Get the room bookings that cover at least one night of a period.
     *
     * Leaves out the bookings that do not hold a room: refunded, cancelled, no-show and
     * overbooked ones, the same way the availability search does.
     *
     * @param int $idHotel
     * @param string $dateFrom first day, Y-m-d
     * @param string $dateTo day after the last day, Y-m-d
     * @return array stays for QloRoomCalendarGrid::build()
     */
    protected function getBookings($idHotel, $dateFrom, $dateTo)
    {
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT bd.`id`, bd.`id_order`, bd.`id_room`, bd.`id_status`, bd.`date_from`, bd.`date_to`,
                bd.`check_out`, bd.`adults`, bd.`children`,
                o.`reference`, c.`firstname`, c.`lastname`, osl.`name` AS `order_state`
            FROM `'._DB_PREFIX_.'htl_booking_detail` bd
            LEFT JOIN `'._DB_PREFIX_.'orders` o ON (o.`id_order` = bd.`id_order`)
            LEFT JOIN `'._DB_PREFIX_.'customer` c ON (c.`id_customer` = bd.`id_customer`)
            LEFT JOIN `'._DB_PREFIX_.'order_state_lang` osl
                ON (osl.`id_order_state` = o.`current_state`
                AND osl.`id_lang` = '.(int) $this->context->language->id.')
            WHERE bd.`id_hotel` = '.(int) $idHotel.'
                AND bd.`is_back_order` = 0
                AND bd.`id` NOT IN ('.OrderReturn::getRefundedBookingIdsSubquery().')
                AND bd.`id_status` NOT IN ('.(int) HotelBookingDetail::STATUS_CANCELLED.', '
                    .(int) HotelBookingDetail::STATUS_NO_SHOW.')
                AND bd.`date_from` < \''.pSQL($dateTo).' 00:00:00\'
                AND bd.`date_to` > \''.pSQL($dateFrom).' 00:00:00\''
        );

        $stays = array();
        if ($rows) {
            foreach ($rows as $row) {
                $row['type'] = QloRoomCalendarGrid::TYPE_BOOKING;
                $row['date_from'] = Tools::substr($row['date_from'], 0, 10);
                $row['date_to'] = Tools::substr($row['date_to'], 0, 10);
                $row['dates_label'] = Tools::displayDate($row['date_from']).' - '.Tools::displayDate($row['date_to']);
                $row['guests'] = (int) $row['adults'] + (int) $row['children'];
                $row['initial'] = Tools::strtoupper(Tools::substr(trim((string) $row['firstname']), 0, 1));
                // a guest who left early no longer holds the room after the check-out
                $checkOut = Tools::substr($row['check_out'], 0, 10);
                if ($row['id_status'] == HotelBookingDetail::STATUS_CHECKED_OUT
                    && $checkOut > $row['date_from']
                    && $checkOut < $row['date_to']
                ) {
                    $row['date_to'] = $checkOut;
                }
                $stays[] = $row;
            }
        }

        return $stays;
    }

    /**
     * Get the date ranges on which rooms are set as temporarily unavailable.
     *
     * @param int $idHotel
     * @param string $dateFrom first day, Y-m-d
     * @param string $dateTo day after the last day, Y-m-d
     * @return array stays for QloRoomCalendarGrid::build()
     */
    protected function getBlockedRanges($idHotel, $dateFrom, $dateTo)
    {
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT rdd.`id_room`, rdd.`date_from`, rdd.`date_to`, rdd.`reason`
            FROM `'._DB_PREFIX_.'htl_room_disable_dates` rdd
            INNER JOIN `'._DB_PREFIX_.'htl_room_information` ri ON (ri.`id` = rdd.`id_room`)
            WHERE ri.`id_hotel` = '.(int) $idHotel.'
                AND rdd.`date_from` < \''.pSQL($dateTo).'\'
                AND rdd.`date_to` > \''.pSQL($dateFrom).'\''
        );

        $stays = array();
        if ($rows) {
            foreach ($rows as $row) {
                $row['type'] = QloRoomCalendarGrid::TYPE_BLOCKED;
                $row['date_from'] = Tools::substr($row['date_from'], 0, 10);
                $row['date_to'] = Tools::substr($row['date_to'], 0, 10);
                $stays[] = $row;
            }
        }

        return $stays;
    }
}
