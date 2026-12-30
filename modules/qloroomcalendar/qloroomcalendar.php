<?php
/**
 * Room Day Chart: a read-only back office page that shows, for one hotel, every room as a
 * column and every night as a row, with the bookings and blocked dates of each room.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__).'/classes/QloRoomCalendarGrid.php';

/**
 * Module that adds the "Room Calendar" page to the Hotel Reservation System menu.
 */
class QloRoomCalendar extends Module
{
    /** Class name of the admin controller, also the name of its menu tab */
    const TAB_CLASS = 'AdminRoomCalendar';

    /** Class name of the menu the tab is placed under */
    const TAB_PARENT_CLASS = 'AdminHotelReservationSystemManagement';

    public function __construct()
    {
        $this->name = 'qloroomcalendar';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'Refugio del Sol';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->dependencies = array('hotelreservationsystem');

        parent::__construct();

        $this->displayName = $this->l('Room Calendar');
        $this->description = $this->l('Shows room status by date: one row per room, one column per day, with guests and nightly prices.');
    }

    /**
     * Install the module and its menu tab.
     *
     * @return bool
     */
    public function install()
    {
        return parent::install() && $this->installTab();
    }

    /**
     * Uninstall the module and remove its menu tab. The module stores no data of its own.
     *
     * @return bool
     */
    public function uninstall()
    {
        return $this->uninstallTab() && parent::uninstall();
    }

    /**
     * Add the "Room Calendar" tab under the Hotel Reservation System menu.
     *
     * @return bool
     */
    public function installTab()
    {
        if (Tab::getIdFromClassName(self::TAB_CLASS)) {
            return true;
        }

        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = self::TAB_CLASS;
        $tab->name = array();
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[$lang['id_lang']] = 'Room Calendar';
        }
        $idParent = (int) Tab::getIdFromClassName(self::TAB_PARENT_CLASS);
        $tab->id_parent = $idParent ? $idParent : (int) Tab::getIdFromClassName('AdminParentOrders');
        $tab->module = $this->name;

        return (bool) $tab->add();
    }

    /**
     * Remove the tabs of this module.
     *
     * @return bool
     */
    public function uninstallTab()
    {
        $moduleTabs = Tab::getCollectionFromModule($this->name);
        if (!empty($moduleTabs)) {
            foreach ($moduleTabs as $moduleTab) {
                $moduleTab->delete();
            }
        }

        return true;
    }
}
