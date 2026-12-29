<?php
/**
 * Builds the cells of the room day chart from rooms, bookings and blocked date ranges.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

/**
 * Pure calculation, no database access: the chart is a table with one column per room and
 * one row per night. A booking from the 10th to the 12th covers the nights of the 10th and
 * the 11th; the room is free again for the night of the 12th.
 */
class QloRoomChartGrid
{
    const CELL_BOOKING = 'booking';
    const CELL_BLOCKED = 'blocked';

    /**
     * List the nights of the chart.
     *
     * @param string $dateFrom first night, Y-m-d
     * @param int $numDays number of nights
     * @param string $today today's date, Y-m-d
     * @return array one entry per night: date, label, month, is_today, is_weekend, is_month_start
     */
    public static function getDays($dateFrom, $numDays, $today)
    {
        $days = array();
        $first = new DateTime($dateFrom.' 00:00:00');
        for ($i = 0; $i < (int) $numDays; $i++) {
            $day = clone $first;
            $day->modify('+'.$i.' day');
            $days[] = array(
                'date' => $day->format('Y-m-d'),
                'label' => $day->format('D j'),
                'month' => $day->format('F Y'),
                'is_today' => $day->format('Y-m-d') == $today,
                'is_weekend' => (int) $day->format('N') >= 6,
                'is_month_start' => $i == 0 || $day->format('j') == '1',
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
     * Build the cells of every room column.
     *
     * Each stay needs id_room, date_from and date_to (Y-m-d, date_to not included) and a type
     * (CELL_BOOKING or CELL_BLOCKED); any other keys are kept for the template. Where two stays
     * of a room overlap, the one that starts first keeps the nights and the other is cut short
     * and marked with 'overlap'.
     *
     * @param array $roomIds ids of the rooms, in column order
     * @param array $stays bookings and blocked ranges
     * @param string $dateFrom first night of the chart, Y-m-d
     * @param int $numDays number of nights in the chart
     * @return array [id_room][night index] => false (free), true (covered by the cell above)
     *               or the stay with: span, total_nights, continues_before, continues_after
     */
    public static function build(array $roomIds, array $stays, $dateFrom, $numDays)
    {
        $numDays = (int) $numDays;
        $grid = array();
        foreach ($roomIds as $idRoom) {
            $grid[(int) $idRoom] = array_fill(0, $numDays, false);
        }

        usort($stays, function ($a, $b) {
            return strcmp($a['date_from'], $b['date_from']);
        });

        foreach ($stays as $stay) {
            $idRoom = (int) $stay['id_room'];
            if (!isset($grid[$idRoom])) {
                continue;
            }
            $start = self::nightsBetween($dateFrom, $stay['date_from']);
            $end = self::nightsBetween($dateFrom, $stay['date_to']);
            $stay['total_nights'] = max(1, $end - $start);
            $stay['continues_before'] = $start < 0;
            $stay['continues_after'] = $end > $numDays;
            $stay['overlap'] = false;
            $start = max(0, $start);
            $end = min($numDays, $end);

            // skip the nights that an earlier stay of the same room already holds
            while ($start < $end && $grid[$idRoom][$start] !== false) {
                $stay['overlap'] = true;
                $start++;
            }
            if ($start >= $end) {
                continue;
            }
            $span = 0;
            while ($start + $span < $end && $grid[$idRoom][$start + $span] === false) {
                $span++;
            }
            if ($start + $span < $end) {
                $stay['overlap'] = true;
            }

            $stay['span'] = $span;
            $grid[$idRoom][$start] = $stay;
            for ($i = 1; $i < $span; $i++) {
                $grid[$idRoom][$start + $i] = true;
            }
        }

        return $grid;
    }

    /**
     * Count the rooms that are booked on each night.
     *
     * @param array $grid result of build()
     * @param int $numDays number of nights in the chart
     * @return array [night index] => number of rooms with a booking
     */
    public static function countBookedRooms(array $grid, $numDays)
    {
        $counts = array_fill(0, (int) $numDays, 0);
        foreach ($grid as $cells) {
            $inBooking = false;
            foreach ($cells as $i => $cell) {
                if (is_array($cell)) {
                    $inBooking = $cell['type'] == self::CELL_BOOKING;
                } elseif ($cell === false) {
                    $inBooking = false;
                }
                if ($inBooking) {
                    $counts[$i]++;
                }
            }
        }

        return $counts;
    }
}
