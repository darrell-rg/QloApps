<?php
/**
 * Back office page of the Room Day Chart module.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

/**
 * Read-only chart of the rooms of one hotel: one column per room, one row per night.
 */
class AdminRoomOccupancyChartController extends ModuleAdminController
{
    /** Number of nights shown when none is chosen */
    const DEFAULT_DAYS = 30;

    /** Choices of the number of nights to show */
    protected static $dayChoices = array(14, 30, 60, 90);

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';

        parent::__construct();

        $this->toolbar_title = $this->l('Room Chart');
    }

    /**
     * Add the chart's stylesheet.
     */
    public function setMedia()
    {
        parent::setMedia();
        $this->addCSS(_MODULE_DIR_.$this->module->name.'/views/css/room-chart.css');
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
     * Render the chart.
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
        $dateFrom = Tools::getValue('chart_from');
        if (!$dateFrom || !Validate::isDateFormat($dateFrom) || !Validate::isDate($dateFrom)) {
            $dateFrom = $today;
        }
        $numDays = (int) Tools::getValue('chart_days');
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
        $grid = QloRoomChartGrid::build(array_keys($rooms), $stays, $dateFrom, $numDays);

        $baseUrl = $this->context->link->getAdminLink('AdminRoomOccupancyChart')
            .'&id_hotel='.(int) $idHotel.'&chart_days='.(int) $numDays;
        $this->context->smarty->assign(array(
            'chart_hotels' => $hotels,
            'chart_id_hotel' => $idHotel,
            'chart_from' => $dateFrom,
            'chart_days' => $numDays,
            'chart_day_choices' => self::$dayChoices,
            'chart_rooms' => $rooms,
            'chart_nights' => QloRoomChartGrid::getDays($dateFrom, $numDays, $today),
            'chart_grid' => $grid,
            'chart_booked' => QloRoomChartGrid::countBookedRooms($grid, $numDays),
            'chart_token' => $this->token,
            'chart_url_prev' => $baseUrl.'&chart_from='.date('Y-m-d', strtotime($dateFrom.' -'.$numDays.' day')),
            'chart_url_next' => $baseUrl.'&chart_from='.$dateTo,
            'chart_url_today' => $baseUrl.'&chart_from='.$today,
            'chart_order_url' => $this->context->link->getAdminLink('AdminOrders').'&vieworder&id_order=',
            'chart_status_assigned' => HotelBookingDetail::STATUS_ASSIGNED,
            'chart_status_checked_in' => HotelBookingDetail::STATUS_CHECKED_IN,
            'chart_status_checked_out' => HotelBookingDetail::STATUS_CHECKED_OUT,
            'chart_room_inactive' => HotelRoomInformation::STATUS_INACTIVE,
        ));

        return $this->context->smarty->fetch(
            dirname(__FILE__).'/../../views/templates/admin/room-chart.tpl'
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
     * Get the rooms of a hotel, in column order: by room type, then by room.
     *
     * @param int $idHotel
     * @return array [id_room] => room_num, id_status, id_product, room_type
     */
    protected function getRooms($idHotel)
    {
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT ri.`id`, ri.`room_num`, ri.`id_status`, ri.`id_product`, pl.`name` AS `room_type`
            FROM `'._DB_PREFIX_.'htl_room_information` ri
            LEFT JOIN `'._DB_PREFIX_.'product_lang` pl
                ON (pl.`id_product` = ri.`id_product`
                AND pl.`id_lang` = '.(int) $this->context->language->id.'
                AND pl.`id_shop` = '.(int) $this->context->shop->id.')
            WHERE ri.`id_hotel` = '.(int) $idHotel.'
            ORDER BY ri.`id_product`, ri.`id`'
        );

        $rooms = array();
        if ($rows) {
            foreach ($rows as $row) {
                $rooms[(int) $row['id']] = $row;
            }
        }

        return $rooms;
    }

    /**
     * Get the room bookings that cover at least one night of a period.
     *
     * Leaves out the bookings that do not hold a room: refunded, cancelled, no-show and
     * overbooked ones, the same way the availability search does.
     *
     * @param int $idHotel
     * @param string $dateFrom first night, Y-m-d
     * @param string $dateTo day after the last night, Y-m-d
     * @return array stays for QloRoomChartGrid::build()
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
                $row['type'] = QloRoomChartGrid::CELL_BOOKING;
                $row['date_from'] = Tools::substr($row['date_from'], 0, 10);
                $row['date_to'] = Tools::substr($row['date_to'], 0, 10);
                $row['dates_label'] = Tools::displayDate($row['date_from']).' - '.Tools::displayDate($row['date_to']);
                // a guest who left early no longer holds the room after the check-out
                $checkOut = Tools::substr($row['check_out'], 0, 10);
                if ($row['id_status'] == HotelBookingDetail::STATUS_CHECKED_OUT
                    && $checkOut > $row['date_from']
                    && $checkOut < $row['date_to']
                ) {
                    $row['date_to'] = $checkOut;
                }
                if ($row['date_to'] > $dateFrom) {
                    $stays[] = $row;
                }
            }
        }

        return $stays;
    }

    /**
     * Get the date ranges on which rooms are set as temporarily unavailable.
     *
     * @param int $idHotel
     * @param string $dateFrom first night, Y-m-d
     * @param string $dateTo day after the last night, Y-m-d
     * @return array stays for QloRoomChartGrid::build()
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
                $row['type'] = QloRoomChartGrid::CELL_BLOCKED;
                $row['date_from'] = Tools::substr($row['date_from'], 0, 10);
                $row['date_to'] = Tools::substr($row['date_to'], 0, 10);
                $row['dates_label'] = Tools::displayDate($row['date_from']).' - '.Tools::displayDate($row['date_to']);
                $stays[] = $row;
            }
        }

        return $stays;
    }
}
