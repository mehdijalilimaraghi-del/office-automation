#requires -Version 5.1
$ErrorActionPreference = 'Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab\PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
$pbx = Get-Module PbxLab
$history = Get-Module TelephonyHistory
& $pbx {
    $xml = [xml]'<document><section name="dialplan"><context name="office_closed"><extension name="closed_message"><condition><action application="playback"/><action application="hangup"/></condition></extension></context><context name="office_closed_after_prompt"><extension><condition><action application="hangup"/></condition></extension></context><context name="office_unavailable"><extension name="no_answer"><condition><action application="hangup"/></condition></extension></context></section></document>'
    Add-PbxCallbackCapture $xml ([pscustomobject]@{ call_flow = [pscustomobject]@{ audio = [pscustomobject]@{ callback_number = 'C:\Test prompts\callback_number.wav'; farewell = 'C:\Test prompts\farewell.wav' } } })
    $closed = $xml.SelectSingleNode('//extension[@name="closed_message"]/condition')
    if ($closed.action[1].application -ne 'execute_extension') { throw 'Closed-hours prompt did not precede number capture.' }
    if ($xml.SelectSingleNode('//context[@name="office_closed_after_prompt"]//action').data -ne 'collect XML office_callback') { throw 'Local greeting handoff bypasses number capture.' }
    if ($xml.SelectSingleNode('//extension[@name="no_answer"]//action').data -ne 'unanswered XML office_callback') { throw 'No-answer route does not collect a number.' }
    if ($xml.SelectSingleNode('//extension[@name="collect_callback"]/condition[@field="${office_external_number}"]').expression -ne '^$') { throw 'Existing caller ID was not protected.' }
    $read = $xml.SelectSingleNode('//action[@application="play_and_get_digits"]')
    if ($read.data -notlike "*office_callback_number*") { throw 'DTMF collection does not store the callback number.' }
    if ($read.data -notlike '11 12 1 15000 * *') { throw 'Star must terminate entry after the eleven digits.' }
    $confirm = $xml.SelectSingleNode('//extension[@name="confirmed_callback"]')
    if ($confirm.SelectSingleNode('condition[@field="${read_terminator_used}"]').expression -ne '^\*$' -or
        $confirm.SelectSingleNode('condition[@field="${office_callback_number}"]').expression -ne '^0[1-9][0-9]{9}$' -or
        $confirm.SelectSingleNode('.//action[@application="playback"]').data -ne 'C:/Test prompts/farewell.wav' -or
        -not $confirm.SelectSingleNode('.//action[@application="hangup"]')) { throw 'Confirmed callback must play farewell and hang up.' }
    if (-not $xml.SelectSingleNode('//extension[@name="discard_unconfirmed_callback"]//action[@application="unset" and @data="office_callback_number"]')) { throw 'Unconfirmed numbers must be discarded.' }
}
& $history {
    $ended = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    $row = @([guid]::NewGuid().ToString(),('a'*64),'office_modem','1002','',($ended-30),$ended,'','NORMAL_CLEARING','','','','','','','','', '',('b'*64),'','NO_ANSWER','09123456789')
    $fact = ConvertFrom-TelephonyCdr ($row -join '|')
    if ($fact.callback_number -ne '09123456789' -or $fact.caller_number -or $fact.result -ne 'missed') { throw 'Callback CDR was not mapped separately.' }
    $row[4] = '02112345678'
    if ((ConvertFrom-TelephonyCdr ($row -join '|')).callback_number) { throw 'Known caller must not use an entered number.' }
    $row[4] = ''
    $row[21] = '123'
    if ((ConvertFrom-TelephonyCdr ($row -join '|')).callback_number) { throw 'Invalid digits were retained.' }
}
Write-Output 'PASS: callback dialplan placement, number validation, and CDR mapping.'
