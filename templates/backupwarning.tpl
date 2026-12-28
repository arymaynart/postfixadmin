<ul class="flash-error">
	<li><span class='error_msg'><b>Warning:</b></span> The backup module of PostfixAdmin is poorly maintained and might contain bugs.
	<li>Please use <tt>mysqldump</tt> to get a reliable backup of your database.
	<li>&nbsp;
	<li>If you still trust this backup module, you can download the database dump:
	<form method="post" action="backup.php">
		<input type="hidden" name="token" value="{$smarty.session.PFA_token|escape:"html"}"/>
		<button type="submit" name="download" value="1" class="mf-btn-secondary">download the database dump now</button>
	</form></li>
</ul>
