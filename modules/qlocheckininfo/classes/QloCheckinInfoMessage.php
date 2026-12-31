<?php
/**
 * Builds the text of a check-in information email from the template written by the hotel.
 *
 * @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Pure text helpers: no database access, so they can be tested on their own.
 */
class QloCheckinInfoMessage
{
    /**
     * Placeholders the hotel can use in the subject and in the message.
     *
     * @return string[]
     */
    public static function getPlaceholders()
    {
        return array(
            '{guest_first_name}',
            '{guest_last_name}',
            '{room_name}',
            '{door_code}',
            '{check_in_date}',
            '{check_out_date}',
            '{room_type}',
            '{hotel_name}',
            '{order_reference}',
        );
    }

    /**
     * Replace the placeholders of a template.
     *
     * @param string $template Text with placeholders such as {door_code}
     * @param array $values Placeholder => value
     * @return string
     */
    public static function fill($template, array $values)
    {
        $replace = array();
        foreach (self::getPlaceholders() as $placeholder) {
            $replace[$placeholder] = isset($values[$placeholder]) ? (string) $values[$placeholder] : '';
        }

        return strtr((string) $template, $replace);
    }

    /**
     * Tell whether a template uses a placeholder.
     *
     * @param string $template
     * @param string $placeholder
     * @return bool
     */
    public static function uses($template, $placeholder)
    {
        return strpos((string) $template, $placeholder) !== false;
    }

    /**
     * Turn the plain text of a message into HTML: text escaped, web addresses made into links
     * and line breaks kept.
     *
     * @param string $text
     * @return string
     */
    public static function toHtml($text)
    {
        $text = str_replace(array("\r\n", "\r"), "\n", trim((string) $text));
        $parts = preg_split('#(https?://[^\s<>"]+)#u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $html = '';
        foreach ($parts as $index => $part) {
            if ($index % 2) {
                // a web address: full stops and commas that end a sentence stay outside the link
                $trail = '';
                while ($part !== '' && strpos('.,;:!?)', Tools::substr($part, -1)) !== false) {
                    $trail = Tools::substr($part, -1).$trail;
                    $part = Tools::substr($part, 0, -1);
                }
                $url = htmlspecialchars($part, ENT_QUOTES, 'UTF-8');
                $html .= '<a href="'.$url.'" target="_blank" style="color:#337ff1">'.$url.'</a>'
                    .htmlspecialchars($trail, ENT_QUOTES, 'UTF-8');
            } else {
                $html .= htmlspecialchars($part, ENT_QUOTES, 'UTF-8');
            }
        }

        return str_replace("\n", "<br />\n", $html);
    }

    /**
     * Protect a value against the changes Mail::Send() makes to every template value
     * (it decodes HTML entities, then strips backslashes), so the value arrives unchanged.
     *
     * @param string $value
     * @return string
     */
    public static function protectForMail($value)
    {
        return addslashes(htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'));
    }

    /**
     * Format a date for a guest, for example "Mar 10, 2027" or "10 mar 2027".
     *
     * @param string $date Date as Y-m-d, a time part is ignored
     * @param string $locale Language code such as "en" or "es"
     * @return string
     */
    public static function formatDate($date, $locale = 'en')
    {
        $day = Tools::substr((string) $date, 0, 10);
        $dateTime = DateTime::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));
        if (!$dateTime) {
            return $day;
        }
        if (class_exists('IntlDateFormatter')) {
            $formatter = new IntlDateFormatter(
                $locale,
                IntlDateFormatter::MEDIUM,
                IntlDateFormatter::NONE,
                'UTC'
            );
            $formatted = $formatter->format($dateTime);
            if ($formatted) {
                return $formatted;
            }
        }

        // without the intl extension: Spanish by hand, English for every other language
        if ($locale == 'es') {
            $months = array('ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic');

            return $dateTime->format('j').' '.$months[(int) $dateTime->format('n') - 1].' '.$dateTime->format('Y');
        }

        return $dateTime->format('M j, Y');
    }
}
