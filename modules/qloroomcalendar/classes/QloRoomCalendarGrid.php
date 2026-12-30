<?php
/**
 * Builds the rows of the room calendar from rooms, bookings and blocked date ranges.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

/**
 * Pure calculation, no database access: the calendar has one row per room and one column
 * per day. A stay is drawn as a bar from the middle of its arrival day to just before the
 * middle of its departure day, so a departure and an arrival on the same day both fit.
 */
class QloRoomCalendarGrid
{
    const TYPE_BOOKING = 'booking';
    const TYPE_BLOCKED = 'blocked';

    const NIGHT_FREE = 'free';
    const NIGHT_BOOKED = 'booked';
    const NIGHT_BLOCKED = 'blocked';

    /** Part of the arrival day's column at which a bar starts */
    const BAR_START = 0.5;

    /** Part of the departure day's column at which a bar ends */
    const BAR_END = 0.38;

    /**
     * List the days of the calendar.
     *
     * @param string $dateFrom first day, Y-m-d
     * @param int $numDays number of days
     * @param string $today today's date, Y-m-d
     * @return array one entry per day: date, weekday, day, month, is_today, is_past, is_weekend, is_month_start
     */
    public static function getDays($dateFrom, $numDays, $today)
    {
        $days = array();
        $first = new DateTime($dateFrom.' 00:00:00');
        for ($i = 0; $i < (int) $numDays; $i++) {
            $day = clone $first;
            $day->modify('+'.$i.' day');
            $date = $day->format('Y-m-d');
            $days[] = array(
                'date' => $date,
                'weekday' => $day->format('D'),
                'day' => $day->format('j'),
                'month' => $day->format('M'),
                'is_today' => $date == $today,
                'is_past' => $date < $today,
                'is_weekend' => (int) $day->format('N') >= 6,
                'is_month_start' => $day->format('j') == '1',
            );
        }

        return $days;
    }

    /**
     * Number of nights between two dates.
     *
     * @param string $dateFrom Y-m-d
     * @param string $dateTo Y-m-d
     * @return int negative if $dateTo is before $dateFrom
     */
    public static function nightsBetween($dateFrom, $dateTo)
    {
        $from = new DateTime(Tools::substr($dateFrom, 0, 10).' 00:00:00');
        $to = new DateTime(Tools::substr($dateTo, 0, 10).' 00:00:00');
        $diff = $from->diff($to);

        return (int) $diff->days * ($diff->invert ? -1 : 1);
    }

    /**
     * Build the calendar row of every room.
     *
     * Each stay needs id_room, date_from and date_to (Y-m-d, date_to is the departure day and
     * is not a night of the stay) and a type (TYPE_BOOKING or TYPE_BLOCKED); any other keys are
     * kept for the template.
     *
     * @param array $roomIds ids of the rooms, in row order
     * @param array $stays bookings and blocked ranges
     * @param string $dateFrom first day of the calendar, Y-m-d
     * @param int $numDays number of days in the calendar
     * @param int $cellWidth width of a day column, in pixels
     * @return array [id_room] => array(
     *               'nights' => [day index] => NIGHT_FREE, NIGHT_BOOKED or NIGHT_BLOCKED,
     *               'reasons' => [day index] => reason of a blocked night,
     *               'bars' => bookings with: left, width (pixels), total_nights,
     *                         continues_before, continues_after, overlap)
     */
    public static function build(array $roomIds, array $stays, $dateFrom, $numDays, $cellWidth)
    {
        $numDays = (int) $numDays;
        $rows = array();
        foreach ($roomIds as $idRoom) {
            $rows[(int) $idRoom] = array(
                'nights' => array_fill(0, $numDays, self::NIGHT_FREE),
                'reasons' => array(),
                'bars' => array(),
            );
        }

        usort($stays, function ($a, $b) {
            return strcmp($a['date_from'], $b['date_from']);
        });

        foreach ($stays as $stay) {
            $idRoom = (int) $stay['id_room'];
            if (!isset($rows[$idRoom])) {
                continue;
            }
            $start = self::nightsBetween($dateFrom, $stay['date_from']);
            $end = self::nightsBetween($dateFrom, $stay['date_to']);
            if ($end <= $start || $end <= 0 || $start >= $numDays) {
                continue;
            }

            if ($stay['type'] == self::TYPE_BLOCKED) {
                for ($i = max(0, $start); $i < min($numDays, $end); $i++) {
                    if ($rows[$idRoom]['nights'][$i] == self::NIGHT_FREE) {
                        $rows[$idRoom]['nights'][$i] = self::NIGHT_BLOCKED;
                        $rows[$idRoom]['reasons'][$i] = isset($stay['reason']) ? $stay['reason'] : '';
                    }
                }
                continue;
            }

            $stay['overlap'] = false;
            for ($i = max(0, $start); $i < min($numDays, $end); $i++) {
                if ($rows[$idRoom]['nights'][$i] == self::NIGHT_BOOKED) {
                    $stay['overlap'] = true;
                }
                $rows[$idRoom]['nights'][$i] = self::NIGHT_BOOKED;
                unset($rows[$idRoom]['reasons'][$i]);
            }

            $stay['total_nights'] = $end - $start;
            $stay['continues_before'] = $start < 0;
            $stay['continues_after'] = $end >= $numDays;
            $left = $stay['continues_before'] ? 0 : ($start + self::BAR_START) * $cellWidth;
            $right = $stay['continues_after'] ? $numDays * $cellWidth : ($end + self::BAR_END) * $cellWidth;
            $stay['left'] = (int) round($left);
            $stay['width'] = (int) round($right - $left);
            $rows[$idRoom]['bars'][] = $stay;
        }

        return $rows;
    }

    /**
     * Count the rooms that are booked on each night.
     *
     * @param array $rows result of build()
     * @param int $numDays number of days in the calendar
     * @return array [day index] => number of rooms with a booking that night
     */
    public static function countBookedRooms(array $rows, $numDays)
    {
        $counts = array_fill(0, (int) $numDays, 0);
        foreach ($rows as $row) {
            foreach ($row['nights'] as $i => $night) {
                if ($night == self::NIGHT_BOOKED) {
                    $counts[$i]++;
                }
            }
        }

        return $counts;
    }
}
