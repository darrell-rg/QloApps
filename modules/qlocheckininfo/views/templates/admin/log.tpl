{*
 * Settings page: latest check-in information emails.
 *}
<div class="panel">
	<div class="panel-heading">
		<i class="icon-list"></i> {l s='Latest emails' mod='qlocheckininfo'}
	</div>
	{if $qci_log}
		<div class="table-responsive">
			<table class="table">
				<thead>
					<tr>
						<th>{l s='Date' mod='qlocheckininfo'}</th>
						<th>{l s='Order' mod='qlocheckininfo'}</th>
						<th>{l s='Room' mod='qlocheckininfo'}</th>
						<th>{l s='Arrival' mod='qlocheckininfo'}</th>
						<th>{l s='Sent to' mod='qlocheckininfo'}</th>
						<th>{l s='Result' mod='qlocheckininfo'}</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$qci_log item=row}
						<tr>
							<td>{dateFormat date=$row.date_upd full=1}</td>
							<td><a href="{$qci_order_link|escape:'html':'UTF-8'}{$row.id_order|intval}">{$row.reference|escape:'html':'UTF-8'}</a></td>
							<td>{$row.room_num|escape:'html':'UTF-8'}</td>
							<td>{if $row.date_from}{dateFormat date=$row.date_from}{/if}</td>
							<td>{$row.email|escape:'html':'UTF-8'}</td>
							<td>
								{if $row.status == $qci_status_sent}
									<span class="badge badge-success">{l s='Sent' mod='qlocheckininfo'}</span>
								{elseif $row.status == $qci_status_failed}
									<span class="badge badge-danger">{l s='Failed' mod='qlocheckininfo'}</span>
									{$row.note|escape:'html':'UTF-8'} ({$row.attempts|intval})
								{else}
									<span class="badge badge-warning">{l s='Not sent' mod='qlocheckininfo'}</span>
									{$row.note|escape:'html':'UTF-8'}
								{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		</div>
	{else}
		<p class="text-muted">{l s='No email has been sent yet.' mod='qlocheckininfo'}</p>
	{/if}
</div>
