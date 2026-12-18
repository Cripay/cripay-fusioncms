<div class="cripay" id="cripay">
	{if $error}
		<div class="alert alert-danger" id="cripay-error">{$error|escape}</div>
	{/if}
	{if $notice}
		<div class="alert alert-info" id="cripay-notice">{$notice|escape}</div>
	{/if}
	{if $order}
		<div class="alert {if $order.status == 'paid'}alert-success{else}alert-info{/if}" id="cripay-order" data-status="{$order.status|escape}">
			<strong>Order {$order.id|escape}: {$order.points|escape} for {$order.price|escape}</strong><br>
			{$order.status_text|escape}
			{if $order.status == 'open' || $order.status == 'pending'}
				<a href="{$order.url|escape}">Check again</a>
			{/if}
		</div>
	{/if}
	{if $ready}
		<p>Pick a package. You pay on Cripay's checkout with a crypto wallet or an exchange, and the {$points_name|escape} are added to your account when the payment is confirmed.</p>
		<p>Your balance: <strong id="cripay-balance">{$balance|escape}</strong> {$points_name|escape}.</p>
		<div class="table-responsive">
			<table class="table cripay-table" id="cripay-packages">
				<colgroup><col class="cripay-col-points"><col class="cripay-col-price"><col class="cripay-col-action"></colgroup>
				<thead><tr><th>Points</th><th>Price</th><th></th></tr></thead>
				<tbody>
				{foreach from=$packages item=package}
					<tr>
						<td>{$package.points|escape} {$points_name|escape}</td>
						<td>{$package.price|escape}</td>
						<td>
							<form method="post" action="{$action|escape}" class="cripay-form">
								<input type="hidden" name="{$csrf_name|escape}" value="{$csrf_hash|escape}">
								<input type="hidden" name="cripay_package" value="{$package.index|escape}">
								<button type="submit" class="nice_button cripay-pay">Pay with crypto</button>
							</form>
						</td>
					</tr>
				{/foreach}
				</tbody>
			</table>
		</div>
		{if $orders}
			<h3 class="cripay-heading">Your latest crypto orders</h3>
			<div class="table-responsive">
				<table class="table cripay-table" id="cripay-orders">
					<colgroup><col class="cripay-col-id"><col><col><col class="cripay-col-status"></colgroup>
					<thead><tr><th>Order</th><th>Points</th><th>Price</th><th>Status</th></tr></thead>
					<tbody>
					{foreach from=$orders item=row}
						<tr>
							<td><a href="{$row.url|escape}">{$row.id|escape}</a></td>
							<td>{$row.points|escape}</td>
							<td>{$row.price|escape}</td>
							<td>{$row.status|capitalize|escape}</td>
						</tr>
					{/foreach}
					</tbody>
				</table>
			</div>
		{/if}
	{/if}
</div>
