{*
* Room Calendar: one row per room, one column per day.
* @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
*}
<div class="panel room-cal-panel">
	<form method="get" action="index.php" class="room-cal-controls">
		<input type="hidden" name="controller" value="AdminRoomCalendar">
		<input type="hidden" name="token" value="{$cal_token|escape:'html':'UTF-8'}">
		<h2 class="room-cal-title">{$cal_title|escape:'html':'UTF-8'}</h2>
		<span class="room-cal-fields">
			{if $cal_hotels|count > 1}
				<select name="id_hotel" class="room-cal-field" onchange="this.form.submit()" aria-label="{l s='Hotel' mod='qloroomcalendar'}">
					{foreach from=$cal_hotels key=id_hotel item=hotel_name}
						<option value="{$id_hotel|intval}"{if $id_hotel == $cal_id_hotel} selected="selected"{/if}>{$hotel_name|escape:'html':'UTF-8'}</option>
					{/foreach}
				</select>
			{else}
				<input type="hidden" name="id_hotel" value="{$cal_id_hotel|intval}">
			{/if}
			<input type="date" name="cal_from" class="room-cal-field" value="{$cal_from|escape:'html':'UTF-8'}" onchange="this.form.submit()" aria-label="{l s='First day' mod='qloroomcalendar'}">
			<select name="cal_days" class="room-cal-field" onchange="this.form.submit()" aria-label="{l s='Number of days' mod='qloroomcalendar'}">
				{foreach from=$cal_day_choices item=choice}
					<option value="{$choice|intval}"{if $choice == $cal_days} selected="selected"{/if}>{$choice|intval} {l s='days' mod='qloroomcalendar'}</option>
				{/foreach}
			</select>
		</span>
		<span class="room-cal-nav">
			<a class="room-cal-btn" href="{$cal_url_today|escape:'html':'UTF-8'}">{l s='Today' mod='qloroomcalendar'}</a>
			<span class="room-cal-arrows">
				<a href="{$cal_url_prev|escape:'html':'UTF-8'}" title="{l s='Earlier' mod='qloroomcalendar'}">&lsaquo;</a>
				<a href="{$cal_url_next|escape:'html':'UTF-8'}" title="{l s='Later' mod='qloroomcalendar'}">&rsaquo;</a>
			</span>
		</span>
	</form>

	{if !$cal_rooms}
		<div class="alert alert-warning">{l s='There are no rooms to show for this hotel.' mod='qloroomcalendar'}</div>
	{else}
		<div class="room-cal-scroll">
			<div class="room-cal" data-booking-url="{$cal_booking_url|escape:'html':'UTF-8'}" data-id-hotel="{$cal_id_hotel|intval}">
				<div class="room-cal-row room-cal-head">
					<div class="room-cal-room"></div>
					<div class="room-cal-track" style="width: {$cal_track_width|intval}px">
						{foreach from=$cal_dates item=day}
							<div class="room-cal-day{if $day.is_today} room-cal-today{/if}{if $day.is_weekend} room-cal-weekend{/if}">
								<span class="room-cal-weekday">{if $day.is_month_start}{$day.month|escape:'html':'UTF-8'}{else}{$day.weekday|escape:'html':'UTF-8'}{/if}</span>
								<span class="room-cal-daynum{if $day.is_month_start} room-cal-month-start{/if}">{$day.day|intval}</span>
							</div>
						{/foreach}
					</div>
				</div>

				{foreach from=$cal_rooms key=id_room item=room}
					{assign var=row value=$cal_rows[$id_room]}
					{assign var=inactive value=($room.id_status == $cal_room_inactive)}
					<div class="room-cal-row{if $inactive} room-cal-row-inactive{/if}">
						<div class="room-cal-room">
							{if $room.image}<img src="{$room.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{else}<span class="room-cal-noimg"><i class="icon-home"></i></span>{/if}
							<span class="room-cal-room-text">
								<span class="room-cal-room-name">{$room.room_num|escape:'html':'UTF-8'}</span>
								<span class="room-cal-room-type">{$room.room_type|escape:'html':'UTF-8'}{if $inactive} · {l s='Inactive' mod='qloroomcalendar'}{/if}</span>
							</span>
						</div>
						<div class="room-cal-track" style="width: {$cal_track_width|intval}px" data-id-room-type="{$room.id_product|intval}" data-room="{$room.room_num|escape:'html':'UTF-8'}">
							{foreach from=$cal_dates key=i item=day}
								{assign var=night value=$row.nights[$i]}
								{if $night == 'booked'}
									<div class="room-cal-cell room-cal-cell-booked"></div>
								{elseif $night == 'blocked' || $inactive}
									<div class="room-cal-cell room-cal-cell-blocked" title="{if $inactive}{l s='Room is inactive' mod='qloroomcalendar'}{else}{l s='Unavailable' mod='qloroomcalendar'}{if !empty($row.reasons[$i])}: {$row.reasons[$i]|escape:'html':'UTF-8'}{/if}{/if}"><s>{$cal_prices[$room.id_product][$i]|escape:'html':'UTF-8'}</s></div>
								{elseif $day.is_past}
									<div class="room-cal-cell room-cal-cell-past"></div>
								{else}
									<div class="room-cal-cell room-cal-cell-free" data-date="{$day.date|escape:'html':'UTF-8'}" title="{l s='Click the first and the last night to book' mod='qloroomcalendar'}">{$cal_prices[$room.id_product][$i]|escape:'html':'UTF-8'}</div>
								{/if}
							{/foreach}
							{foreach from=$row.bars item=bar}
								<a class="room-cal-bar {if $bar.id_status == $cal_status_checked_in}room-cal-in-house{elseif $bar.id_status == $cal_status_checked_out}room-cal-departed{else}room-cal-reserved{/if}{if $bar.continues_before} room-cal-open-left{/if}{if $bar.continues_after} room-cal-open-right{/if}"
									style="left: {$bar.left|intval}px; width: {$bar.width|intval}px"
									href="{$cal_order_url|escape:'html':'UTF-8'}{$bar.id_order|intval}"
									title="{$bar.firstname|escape:'html':'UTF-8'} {$bar.lastname|escape:'html':'UTF-8'}, {$bar.dates_label|escape:'html':'UTF-8'}, {$bar.total_nights|intval} {if $bar.total_nights == 1}{l s='night' mod='qloroomcalendar'}{else}{l s='nights' mod='qloroomcalendar'}{/if}, {$bar.guests|intval} {if $bar.guests == 1}{l s='guest' mod='qloroomcalendar'}{else}{l s='guests' mod='qloroomcalendar'}{/if}, #{$bar.id_order|intval} {$bar.reference|escape:'html':'UTF-8'}{if $bar.order_state}: {$bar.order_state|escape:'html':'UTF-8'}{/if}{if $bar.overlap}. {l s='Overlaps another booking of this room' mod='qloroomcalendar'}{/if}">
									<span class="room-cal-avatar">{$bar.initial|escape:'html':'UTF-8'}</span>
									<span class="room-cal-guest">{$bar.firstname|escape:'html':'UTF-8'}{if $bar.guests > 1} +{$bar.guests - 1}{/if}</span>
									{if $bar.overlap}<i class="icon-warning-sign room-cal-warning"></i>{/if}
								</a>
							{/foreach}
						</div>
					</div>
				{/foreach}

				<div class="room-cal-row room-cal-foot">
					<div class="room-cal-room"><span class="room-cal-room-text"><span class="room-cal-room-type">{l s='Rooms booked' mod='qloroomcalendar'}</span></span></div>
					<div class="room-cal-track" style="width: {$cal_track_width|intval}px">
						{foreach from=$cal_dates key=i item=day}
							<div class="room-cal-count{if $cal_booked[$i] == $cal_rooms|count} room-cal-count-full{/if}">{$cal_booked[$i]|intval}/{$cal_rooms|count}</div>
						{/foreach}
					</div>
				</div>
			</div>
		</div>

		<div class="room-cal-selection" hidden data-night="{l s='night' mod='qloroomcalendar'}" data-nights="{l s='nights' mod='qloroomcalendar'}">
			<span class="room-cal-selection-text"><strong class="room-cal-selection-room"></strong> <span class="room-cal-selection-dates"></span> · <span class="room-cal-selection-nights"></span></span>
			<a class="room-cal-selection-book" href="#">{l s='Book these dates' mod='qloroomcalendar'}</a>
			<a class="room-cal-selection-clear" href="#" title="{l s='Clear the selection' mod='qloroomcalendar'}">&times;</a>
		</div>

		<p class="room-cal-legend">
			<span class="room-cal-key room-cal-reserved"></span> {l s='Reserved' mod='qloroomcalendar'}
			<span class="room-cal-key room-cal-in-house"></span> {l s='Checked in' mod='qloroomcalendar'}
			<span class="room-cal-key room-cal-departed"></span> {l s='Checked out' mod='qloroomcalendar'}
			<span class="room-cal-key room-cal-key-blocked"><s>$</s></span> {l s='Unavailable' mod='qloroomcalendar'}
			<span class="room-cal-note">{l s='A bar runs from the arrival day to the departure day. Prices are for one night, before tax. Click a guest to open the order. To book, click the first and the last free night of a room, or drag across them.' mod='qloroomcalendar'}</span>
		</p>
	{/if}
</div>
