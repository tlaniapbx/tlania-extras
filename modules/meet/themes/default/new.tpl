{if $videomode eq 'input'}
<div class='panel panel-neon'>
<div class='panel-heading'>
<div class='panel-title'>
{$STARTNEW|escape:'html'}
</div>
</div>
<div class='panel-body'>
<form method="POST" role='form'>
<input type='hidden' name='action' value='create'>
<input type='hidden' name='meet_csrf' value='{$MEET_CSRF|escape:'html'}'>
<div class='form-group'>
<div>{$invite.LABEL}:
{if $ISADMIN}<a href='?edittemplate=1' title='{$CONFEMAIL|escape:'html'}'><i class='fa fa-cog'></i></a>{/if}
</div>
{$invite.INPUT}
<input class="button col-md-2 col-sm-12 col-md-offset-1 col-sm-offset-0" type="submit" name="save" value="{$STARTCONF|escape:'html'}">
</div>
</form>
</div>
</div>
<div class='panel panel-neon'>
<div class='panel-heading'>
<div class='panel-title'>
{$JOINEXISTING|escape:'html'}
</div>
</div>
<div class='panel-body'>
<form method="POST" role='form'>
<input type='hidden' name='action' value='join'>
<input type='hidden' name='meet_csrf' value='{$MEET_CSRF|escape:'html'}'>
<div class='form-group'>
<div>
{$join.LABEL}:
</div>
{$join.INPUT}
<input class="button col-md-2 col-sm-12 col-md-offset-1 col-sm-offset-0" type="submit" name="save" value="{$JOINCONF|escape:'html'}">
</div>
</form>
</div>
</div>
<div class='alert alert-neon text-right'>Powered by <a href='https://sfu.mirotalk.com/' rel='external noopener noreferrer'>MiroTalk</a></div>
{elseif $videomode eq 'template'}

<div class='panel panel-neon'>
<div class='panel-heading'>
<div class='panel-title'>
{$EDITTEMPLATE|escape:'html'}
</div>
</div>
<div class='panel-body'>
<form method="POST" role='form'>
<input type='hidden' name='action' value='savetemplate'>
<input type='hidden' name='meet_csrf' value='{$MEET_CSRF|escape:'html'}'>

<div class='row'>
<div class='col-md-12'>{$SUBJECT|escape:'html'}:</div>
</div>
<div class='row'>
<div class='col-md-8'>
<input type=text name='emailsubject' class='form-control col-md-8' maxlength='255' value='{$emailsubject|escape:'html'}'>
</div>
</div>
<div class='panel'></div>
<div class='row'>
<div class='col-md-12'>{$CONTENT|escape:'html'}:</div>
<div class='col-md-8'>
<textarea id='emailcontent' name='emailcontent' class='form-control col-md-8' rows='10'>{$emailcontent|escape:'html'}</textarea>
</div>
</div>
<br/>
<div class='row'>
<div class='col-md-12'>
<input class="button" type="submit" name="savetemplate" value="{$SAVE|escape:'html'}">
<input class="button" type="submit" name="cancel" value="{$CANCEL|escape:'html'}">
</div>
</div>
</form>
</div>
</div>

{elseif $videomode eq 'video'}
<div id='meet'>

<iframe
    allow="camera; microphone; display-capture; fullscreen; clipboard-read; clipboard-write; autoplay"
    src="https://issabel.video/{$roomid|escape:'url'}"
    style="height: 100vh; width: 100vw; border: 0px;"
></iframe>

</div>
{/if}
