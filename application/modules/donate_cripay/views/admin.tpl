<div class="cripay-admin" id="cripay-admin">
	{if $error}
		<div class="alert alert-danger" id="cripay-error">{$error|escape}</div>
	{/if}
	{if $saved}
		<div class="alert alert-success" id="cripay-saved">{$saved|escape}</div>
	{/if}
	{if $cripay}
		<table class="table">
			<tbody>
				<tr><th scope="row">Webhook URL</th><td><code id="cripay-webhook-url" class="cripay-code">{$webhook_url|escape}</code><br>Add it in the Cripay console → Developers → Webhooks.</td></tr>
				<tr><th scope="row">Player page</th><td><code class="cripay-code">{$player_url|escape}</code><br>Listed on the Donate page as "Cripay".</td></tr>
				<tr><th scope="row">Mode</th><td>{$mode|escape}. Site: {$site|escape}.</td></tr>
				<tr><th scope="row">Status</th><td>
					{if $problems}
						<ul id="cripay-problems">
						{foreach from=$problems item=problem}
							<li>{$problem|escape}</li>
						{/foreach}
						</ul>
					{else}
						<span id="cripay-ready" class="text-success">Ready: signed-in players can pay with crypto on the player page.</span>
					{/if}
				</td></tr>
			</tbody>
		</table>

		<div class="card mt-3">
		<div class="card-header">Settings</div>
		<div class="card-body">
		<form action="{$action|escape}" method="post" id="cripay-settings">
			<input type="hidden" name="{$csrf_name|escape}" value="{$csrf_hash|escape}">
			<label>Status</label>
			<div>
				<label class="form-check-inline"><input type="radio" name="enabled" value="1"{if $enabled} checked{/if}> On</label>
				<label class="form-check-inline"><input type="radio" name="enabled" value="0"{if !$enabled} checked{/if}> Off</label>
			</div>
			<span class="form-text">Turns the player page on.</span>
			<label for="cripay-points">Points to add</label>
			<select id="cripay-points" name="points" class="form-control">
				<option value="dp"{if $points == 'dp'} selected{/if}>Donation points (dp)</option>
				<option value="vp"{if $points == 'vp'} selected{/if}>Vote points (vp)</option>
			</select>
			<span class="form-text">The FusionCMS balance a paid package adds to. Players spend donation points in the Store.</span>
			{foreach from=$fields item=field}
				<label for="cripay-{$field.name|escape}">{$field.label|escape}</label>
				{if $field.type == 'textarea'}
					<textarea id="cripay-{$field.name|escape}" name="{$field.name|escape}" rows="5" class="form-control">{$field.value|escape}</textarea>
				{else}
					<input id="cripay-{$field.name|escape}" type="{$field.type|escape}" name="{$field.name|escape}" value="{$field.value|escape}" placeholder="{$field.placeholder|escape}" class="form-control"{if $field.type == 'password'} autocomplete="off"{/if}>
				{/if}
				<span class="form-text">{$field.help|escape}</span>
			{/foreach}
			<button type="submit" name="cripay_save" value="1" class="relative font-sans font-normal text-sm inline-flex items-center justify-center leading-5 no-underline h-8 px-3 py-2 space-x-1 border nui-focus transition-all duration-300 disabled:opacity-60 disabled:cursor-not-allowed hover:enabled:shadow-none text-muted-700 border-muted-300 dark:text-white dark:bg-muted-700 dark:border-muted-600 dark:hover:enabled:bg-muted-600 hover:enabled:bg-muted-50 dark:active:enabled:bg-muted-700/70 active:enabled:bg-muted-100 rounded-md mt-3">Save settings</button>
		</form>
		</div>
		</div>

		<div class="card mt-3">
		<div class="card-header">Orders</div>
		<div class="card-body">
		{if $orders}
			<div class="table-responsive">
				<table class="table cripay-table" id="cripay-admin-orders">
					<colgroup><col style="width:6%"><col style="width:12%"><col style="width:9%"><col style="width:10%"><col style="width:7%"><col style="width:14%"><col style="width:30%"><col style="width:12%"></colgroup>
					<thead><tr><th>Order</th><th>Account</th><th>Points</th><th>Price</th><th>Status</th><th>Cripay payment</th><th>Note</th><th>Updated</th></tr></thead>
					<tbody>
					{foreach from=$orders item=row}
						<tr>
							<td>{$row.id|escape}</td>
							<td>{$row.username|escape} ({$row.account_id|escape})</td>
							<td>{$row.points_text|escape}</td>
							<td>{$row.amount|escape} {$row.currency|escape}</td>
							<td>{$row.status|escape}</td>
							<td>{$row.payment_id|escape}</td>
							<td>{$row.note|escape}</td>
							<td>{$row.updated|escape}</td>
						</tr>
					{/foreach}
					</tbody>
				</table>
			</div>
		{else}
			<p>No orders yet.</p>
		{/if}
		</div>
		</div>
	{/if}
</div>
