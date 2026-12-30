/**
 * Room Calendar: choose free nights of one room, then open the Book Now page for them.
 *
 * Click the first night, then the last night in the same row (or drag across them). The
 * departure date sent to the booking page is the day after the last chosen night.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var calendar = document.querySelector('.room-cal[data-booking-url]');
        var panel = document.querySelector('.room-cal-selection');
        if (!calendar || !panel) {
            return;
        }

        var anchor = null; // first cell that was chosen
        var selected = []; // chosen cells, in date order
        var dragging = false;
        var dragMoved = false;

        function cellsOfRow(cell) {
            return Array.prototype.slice.call(cell.parentNode.querySelectorAll('.room-cal-cell'));
        }

        /** Cells from one cell to another in the same row, or null if a night between them is not free. */
        function rangeBetween(a, b) {
            if (a.parentNode !== b.parentNode) {
                return null;
            }
            var cells = cellsOfRow(a);
            var from = Math.min(cells.indexOf(a), cells.indexOf(b));
            var to = Math.max(cells.indexOf(a), cells.indexOf(b));
            var range = cells.slice(from, to + 1);
            for (var i = 0; i < range.length; i++) {
                if (!range[i].hasAttribute('data-date')) {
                    return null;
                }
            }
            return range;
        }

        function nextDay(date) {
            var parts = date.split('-');
            var day = new Date(Date.UTC(+parts[0], +parts[1] - 1, +parts[2] + 1));
            return day.toISOString().slice(0, 10);
        }

        function show(range) {
            selected.forEach(function (cell) {
                cell.classList.remove('room-cal-cell-selected');
            });
            selected = range;
            selected.forEach(function (cell) {
                cell.classList.add('room-cal-cell-selected');
            });
            if (!selected.length) {
                panel.hidden = true;
                return;
            }
            var track = selected[0].parentNode;
            var dateFrom = selected[0].getAttribute('data-date');
            var dateTo = nextDay(selected[selected.length - 1].getAttribute('data-date'));
            var nights = selected.length;
            panel.querySelector('.room-cal-selection-room').textContent = track.getAttribute('data-room');
            panel.querySelector('.room-cal-selection-dates').textContent = dateFrom + ' \u2192 ' + dateTo;
            panel.querySelector('.room-cal-selection-nights').textContent =
                nights + ' ' + (nights === 1 ? panel.getAttribute('data-night') : panel.getAttribute('data-nights'));
            panel.querySelector('.room-cal-selection-book').href = calendar.getAttribute('data-booking-url')
                + '&id_hotel=' + encodeURIComponent(calendar.getAttribute('data-id-hotel'))
                + '&id_room_type=' + encodeURIComponent(track.getAttribute('data-id-room-type'))
                + '&date_from=' + encodeURIComponent(dateFrom)
                + '&date_to=' + encodeURIComponent(dateTo);
            panel.hidden = false;
        }

        function clear() {
            anchor = null;
            show([]);
        }

        function freeCell(target) {
            var cell = target.closest ? target.closest('.room-cal-cell[data-date]') : null;
            return cell && calendar.contains(cell) ? cell : null;
        }

        calendar.addEventListener('mousedown', function (event) {
            var cell = freeCell(event.target);
            if (!cell || event.button !== 0) {
                return;
            }
            event.preventDefault();
            var range = anchor && selected.length === 1 ? rangeBetween(anchor, cell) : null;
            if (range && cell !== anchor) {
                // second click: the last night
                show(range);
                anchor = null;
                return;
            }
            anchor = cell;
            dragging = true;
            dragMoved = false;
            show([cell]);
        });

        calendar.addEventListener('mouseover', function (event) {
            if (!dragging) {
                return;
            }
            var cell = freeCell(event.target);
            var range = cell ? rangeBetween(anchor, cell) : null;
            if (range) {
                dragMoved = dragMoved || range.length > 1;
                show(range);
            }
        });

        document.addEventListener('mouseup', function () {
            if (dragging && dragMoved) {
                anchor = null; // a drag is a finished choice; a plain click waits for the last night
            }
            dragging = false;
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                clear();
            }
        });

        panel.querySelector('.room-cal-selection-clear').addEventListener('click', function (event) {
            event.preventDefault();
            clear();
        });
    });
})();
