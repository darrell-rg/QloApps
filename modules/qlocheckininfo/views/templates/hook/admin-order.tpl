{*
 * Order page of the back office: check-in information email of each room of the order.
 *}
<div class="row">
	<div class="col-lg-12">
		<div class="panel" id="qci_order_panel">
			<div class="panel-heading">
				<i class="icon-envelope"></i> {l s='Check-in information email' mod='qlocheckininfo'}
			</div>
			{if $qci_result == $qci_status_sent}
				<div class="alert alert-success">{l s='The check-in information email was handed to the mail system.' mod='qlocheckininfo'}</div>
			{elseif $qci_result == $qci_status_failed}
				<div class="alert alert-danger">{l s='The check-in information email could not be sent. See the reason below.' mod='qlocheckininfo'}</div>
			{elseif $qci_result == $qci_status_skipped}
				<div class="alert alert-warning">{l s='The check-in information email was not sent. See the reason below.' mod='qlocheckininfo'}</div>
			{/if}
			{if !$qci_active}
				<p class="text-muted">{l s='Automatic sending is switched off in the module settings.' mod='qlocheckininfo'}</p>
			{/if}
			<div class="table-responsive">
				<table class="table">
					<thead>
						<tr>
							<th>{l s='Room' mod='qlocheckininfo'}</th>
							<th>{l s='Stay' mod='qlocheckininfo'}</th>
							<th>{l s='Email' mod='qlocheckininfo'}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						{foreach from=$qci_bookings item=booking}
							<tr>
								<td>{$booking.room_num|escape:'html':'UTF-8'}</td>
								<td>{$booking.dates_label|escape:'html':'UTF-8'}</td>
								<td>
									{if $booking.log_status == $qci_status_sent}
										<span class="badge badge-success">{l s='Sent' mod='qlocheckininfo'}</span>
										{$booking.log_date_label|escape:'html':'UTF-8'} &ndash; {$booking.log_email|escape:'html':'UTF-8'}
									{elseif $booking.log_status}
										<span class="badge badge-danger">{l s='Not sent' mod='qlocheckininfo'}</span>
										{$booking.log_date_label|escape:'html':'UTF-8'} &ndash; {$booking.log_note|escape:'html':'UTF-8'}
									{elseif !$booking.is_automatic || !$qci_active}
										{l s='Will not be sent automatically' mod='qlocheckininfo'}
									{elseif $booking.planned_label}
										{l s='Planned for' mod='qlocheckininfo'} {$booking.planned_label|escape:'html':'UTF-8'}
									{else}
										{l s='Will be sent within the hour' mod='qlocheckininfo'}
									{/if}
								</td>
								<td class="text-right">
									<form action="{$qci_action|escape:'html':'UTF-8'}" method="post" class="form-inline">
										<input type="hidden" name="id_order" value="{$qci_id_order|intval}" />
										<input type="hidden" name="id_htl_booking" value="{$booking.id_htl_booking|intval}" />
										<button type="submit" name="qciSendNow" value="1" class="btn btn-default">
											<i class="icon-send"></i>
											{if $booking.log_status == $qci_status_sent}{l s='Send again' mod='qlocheckininfo'}{else}{l s='Send now' mod='qlocheckininfo'}{/if}
										</button>
									</form>
								</td>
							</tr>
						{/foreach}
					</tbody>
				</table>
			</div>
		</div>
	</div>
</div>
