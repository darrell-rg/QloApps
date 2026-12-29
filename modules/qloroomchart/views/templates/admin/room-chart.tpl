{*
* Room Day Chart: one column per room, one row per night.
* @license https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
*}
<div class="panel room-chart-panel">
	<div class="panel-heading"><i class="icon-calendar"></i> {l s='Room Chart' mod='qloroomchart'}</div>

	<form method="get" action="index.php" class="form-inline room-chart-controls">
		<input type="hidden" name="controller" value="AdminRoomOccupancyChart">
		<input type="hidden" name="token" value="{$chart_token|escape:'html':'UTF-8'}">
		<a class="btn btn-default" href="{$chart_url_prev|escape:'html':'UTF-8'}"><i class="icon-chevron-left"></i> {l s='Earlier' mod='qloroomchart'}</a>
		<a class="btn btn-default" href="{$chart_url_today|escape:'html':'UTF-8'}">{l s='Today' mod='qloroomchart'}</a>
		<a class="btn btn-default" href="{$chart_url_next|escape:'html':'UTF-8'}">{l s='Later' mod='qloroomchart'} <i class="icon-chevron-right"></i></a>
		{if $chart_hotels|count > 1}
			<label for="room-chart-hotel">{l s='Hotel' mod='qloroomchart'}</label>
			<select id="room-chart-hotel" name="id_hotel" class="form-control">
				{foreach from=$chart_hotels key=id_hotel item=hotel_name}
					<option value="{$id_hotel|intval}"{if $id_hotel == $chart_id_hotel} selected="selected"{/if}>{$hotel_name|escape:'html':'UTF-8'}</option>
				{/foreach}
			</select>
		{else}
			<input type="hidden" name="id_hotel" value="{$chart_id_hotel|intval}">
		{/if}
		<label for="room-chart-from">{l s='From' mod='qloroomchart'}</label>
		<input id="room-chart-from" type="date" name="chart_from" class="form-control" value="{$chart_from|escape:'html':'UTF-8'}">
		<label for="room-chart-days">{l s='Nights' mod='qloroomchart'}</label>
		<select id="room-chart-days" name="chart_days" class="form-control">
			{foreach from=$chart_day_choices item=choice}
				<option value="{$choice|intval}"{if $choice == $chart_days} selected="selected"{/if}>{$choice|intval}</option>
			{/foreach}
		</select>
		<button type="submit" class="btn btn-primary">{l s='Show' mod='qloroomchart'}</button>
	</form>

	<p class="room-chart-legend">
		<span class="room-chart-key room-chart-reserved"></span> {l s='Reserved' mod='qloroomchart'}
		<span class="room-chart-key room-chart-in-house"></span> {l s='Checked in' mod='qloroomchart'}
		<span class="room-chart-key room-chart-departed"></span> {l s='Checked out' mod='qloroomchart'}
		<span class="room-chart-key room-chart-blocked"></span> {l s='Unavailable' mod='qloroomchart'}
		<span class="room-chart-note">{l s='Each row is one night: a guest who leaves on a date does not hold the room on that row.' mod='qloroomchart'}</span>
	</p>

	{if !$chart_rooms}
		<div class="alert alert-warning">{l s='There are no rooms to show for this hotel.' mod='qloroomchart'}</div>
	{else}
		<div class="room-chart-scroll">
			<table class="room-chart">
				<thead>
					<tr>
						<th class="room-chart-date">{l s='Night of' mod='qloroomchart'}</th>
						{foreach from=$chart_rooms item=room}
							<th{if $room.id_status == $chart_room_inactive} class="room-chart-room-inactive"{/if}>
								<span class="room-chart-room">{$room.room_num|escape:'html':'UTF-8'}</span>
								<span class="room-chart-type">{$room.room_type|escape:'html':'UTF-8'}</span>
								{if $room.id_status == $chart_room_inactive}<span class="room-chart-type">{l s='Inactive' mod='qloroomchart'}</span>{/if}
							</th>
						{/foreach}
						<th class="room-chart-count">{l s='Booked' mod='qloroomchart'}</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$chart_nights key=i item=night}
						<tr class="{if $night.is_today}room-chart-today{/if}{if $night.is_weekend} room-chart-weekend{/if}{if $night.is_month_start} room-chart-month-start{/if}">
							<th class="room-chart-date">
								{if $night.is_month_start}<span class="room-chart-month">{$night.month|escape:'html':'UTF-8'}</span>{/if}
								{$night.label|escape:'html':'UTF-8'}{if $night.is_today} <span class="room-chart-today-tag">{l s='Today' mod='qloroomchart'}</span>{/if}
							</th>
							{foreach from=$chart_rooms key=id_room item=room}
								{assign var=cell value=$chart_grid[$id_room][$i]}
								{if $cell === false}
									<td class="room-chart-free"></td>
								{elseif $cell !== true}
									{if $cell.type == 'booking'}
										<td rowspan="{$cell.span|intval}" class="room-chart-stay {if $cell.id_status == $chart_status_checked_in}room-chart-in-house{elseif $cell.id_status == $chart_status_checked_out}room-chart-departed{else}room-chart-reserved{/if}{if $cell.continues_before} room-chart-open-top{/if}{if $cell.continues_after} room-chart-open-bottom{/if}">
											<div class="room-chart-stay-inner" style="max-height: {$cell.span * 30 - 5}px" title="{$cell.firstname|escape:'html':'UTF-8'} {$cell.lastname|escape:'html':'UTF-8'}, {$cell.dates_label|escape:'html':'UTF-8'}, #{$cell.id_order|intval}{if $cell.order_state}: {$cell.order_state|escape:'html':'UTF-8'}{/if}">
												<a href="{$chart_order_url|escape:'html':'UTF-8'}{$cell.id_order|intval}" title="{l s='View order' mod='qloroomchart'}">{$cell.firstname|escape:'html':'UTF-8'} {$cell.lastname|escape:'html':'UTF-8'}</a>
												<span class="room-chart-stay-dates">{$cell.dates_label|escape:'html':'UTF-8'}</span>
												<span class="room-chart-stay-meta">{$cell.total_nights|intval} {if $cell.total_nights == 1}{l s='night' mod='qloroomchart'}{else}{l s='nights' mod='qloroomchart'}{/if}, {$cell.adults + $cell.children} {if $cell.adults + $cell.children == 1}{l s='guest' mod='qloroomchart'}{else}{l s='guests' mod='qloroomchart'}{/if}</span>
												<span class="room-chart-stay-meta">#{$cell.id_order|intval} {$cell.reference|escape:'html':'UTF-8'}{if $cell.order_state}: {$cell.order_state|escape:'html':'UTF-8'}{/if}</span>
												{if $cell.overlap}<span class="room-chart-warning"><i class="icon-warning-sign"></i> {l s='Overlaps another booking of this room' mod='qloroomchart'}</span>{/if}
											</div>
										</td>
									{else}
										<td rowspan="{$cell.span|intval}" class="room-chart-stay room-chart-blocked">
											<div class="room-chart-stay-inner" style="max-height: {$cell.span * 30 - 5}px" title="{$cell.dates_label|escape:'html':'UTF-8'}{if $cell.reason}, {$cell.reason|escape:'html':'UTF-8'}{/if}">
												<strong>{l s='Unavailable' mod='qloroomchart'}</strong>
												<span class="room-chart-stay-dates">{$cell.dates_label|escape:'html':'UTF-8'}</span>
												{if $cell.reason}<span class="room-chart-stay-meta">{$cell.reason|escape:'html':'UTF-8'}</span>{/if}
											</div>
										</td>
									{/if}
								{/if}
							{/foreach}
							<td class="room-chart-count">{$chart_booked[$i]|intval} / {$chart_rooms|count}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		</div>
	{/if}
</div>
