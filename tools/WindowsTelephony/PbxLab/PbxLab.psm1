#requires -Version 5.1
$ErrorActionPreference='Stop'
function New-LabSecret { $rng=[Security.Cryptography.RandomNumberGenerator]::Create();try{$data=New-Object byte[] 24;$rng.GetBytes($data);return ([BitConverter]::ToString($data)).Replace('-','').ToLowerInvariant()}finally{$rng.Dispose()} }
function Read-PbxLabState([string]$Root){$state=Get-Content -LiteralPath (Join-Path $Root 'lab-state.json') -Raw -Encoding UTF8|ConvertFrom-Json;if($state.report_type -ne 'office_pbx_lab' -or $state.schema_version -ne 1){throw 'Not an Office Automation lab profile'};return $state}
function Write-LabConfiguration([string]$Root,$LabState,[switch]$ConfigurationOnly){
    $template=[IO.File]::ReadAllText((Join-Path $PSScriptRoot 'freeswitch.template.xml'))
    $users=New-Object Text.StringBuilder
    foreach($account in $LabState.accounts){$callerName=if($account.caller_display_name){[string]$account.caller_display_name}elseif($account.label){[string]$account.label}else{'Extension '+$account.extension};$callerName=[Security.SecurityElement]::Escape((([regex]::Replace($callerName,'[^\p{L}\p{M}\p{N} \u200c._()—-]','')).Trim()+' ('+$account.extension+')'));[void]$users.Append(('<user id="'+$account.extension+'"><params><param name="password" value="'+$account.password+'"/></params><variables><variable name="user_context" value="office_lab"/><variable name="effective_caller_id_number" value="'+$account.extension+'"/><variable name="effective_caller_id_name" value="'+$callerName+'"/></variables></user>'))}
    $xml=$template.Replace('__IP__',$LabState.bind_address).Replace('__SIP_PORT__',[string]$LabState.sip_port).Replace('__ESL_PORT__',[string]$LabState.esl_port).Replace('__ESL_SECRET__',$LabState.esl_secret).Replace('__EXTENSIONS__',(($LabState.accounts|ForEach-Object {$_.extension})-join '|')).Replace('__USERS__',$users.ToString())
    $validation=New-Object Xml.XmlDocument;$validation.XmlResolver=$null;$validation.PreserveWhitespace=$true;$validation.LoadXml($xml)
    $zones=[Xml.XmlDocument]::new();$zones.XmlResolver=$null;$zones.Load((Join-Path $PSScriptRoot 'timezones.conf.xml'))
    [void]$validation.SelectSingleNode('/document/section[@name="configuration"]').AppendChild($validation.ImportNode($zones.DocumentElement,$true))
    $xml=$validation.OuterXml
    if($LabState.ivr -and $LabState.ivr.enabled){
        $menu=$LabState.ivr
        $prompt=[Security.SecurityElement]::Escape([string]$menu.prompt_path)
        $timeout=[int]$menu.timeout_seconds*1000;$retries=[int]$menu.retries;$operator=$menu.operator_number
        $noInputAction=if($menu.no_input_action){[string]$menu.no_input_action}else{'legacy'}
        $maxTimeouts=if($noInputAction -eq 'repeat'){[int]::MaxValue}elseif($noInputAction -eq 'transfer'){1}else{$retries}
        $timeoutDestination=if($noInputAction -eq 'transfer'){$menu.no_input_number}else{$operator}
        $timeoutExec=if($noInputAction -eq 'repeat'){''}else{' exec-on-max-timeouts="transfer '+$timeoutDestination+' XML office_lab"'}
        $entries=New-Object Text.StringBuilder
        foreach($choice in $menu.choices){[void]$entries.Append(('<entry action="menu-exec-app" digits="'+$choice.digit+'" param="transfer '+$choice.number+' XML office_lab"/>'))}
        foreach($account in $LabState.accounts){[void]$entries.Append(('<entry action="menu-exec-app" digits="'+$account.extension+'" param="transfer '+$account.extension+' XML office_lab"/>'))}
        $fragment=$validation.CreateDocumentFragment()
        $fragment.InnerXml='<configuration name="ivr.conf"><menus><menu name="office_main" greet-long="'+$prompt+'" greet-short="'+$prompt+'" timeout="'+$timeout+'" inter-digit-timeout="1500" max-failures="'+$retries+'" max-timeouts="'+$maxTimeouts+'" digit-len="6" exec-on-max-failures="transfer '+$operator+' XML office_lab"'+$timeoutExec+'>'+$entries.ToString()+'</menu></menus></configuration>'
        $initialMenu=$fragment.SelectSingleNode('configuration/menus/menu').CloneNode($true)
        $initialMenu.SetAttribute('name','office_modem_after_greeting');$initialMenu.SetAttribute('greet-long','silence_stream://100')
        [void]$fragment.SelectSingleNode('configuration/menus').AppendChild($initialMenu)
        [void]$validation.SelectSingleNode('/document/section[@name="configuration"]').AppendChild($fragment)
        $fragment=$validation.CreateDocumentFragment();$fragment.InnerXml='<extension name="office_ivr"><condition field="destination_number" expression="^9197$"><action application="answer"/><action application="sched_hangup" data="+86400 NORMAL_CLEARING"/><action application="ivr" data="office_main"/></condition></extension>'
        [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]/context').AppendChild($fragment)
        $xml=$validation.OuterXml
    }
    if($LabState.modem_gateway){
        $gateway=$LabState.modem_gateway
        if($gateway.username -ne 'office_modem' -or $gateway.password -notmatch '\A[a-f0-9]{48}\z' -or $gateway.destination -notmatch '\A[1-9][0-9]{2,5}\z'){throw 'Invalid gateway identity'}
        $allowed=@($LabState.accounts.extension);if($LabState.ivr -and $LabState.ivr.enabled){$allowed+='9197'};if($LabState.fax -and $LabState.fax.enabled){$allowed+=[string]$LabState.fax.number}
        if($gateway.destination -notin $allowed){throw 'Existing modem gateway destination is missing; select another destination before applying this configuration.'}
        $fragment=$validation.CreateDocumentFragment()
        $fragment.InnerXml='<user id="office_modem"><params><param name="password" value="'+$gateway.password+'"/></params><variables><variable name="user_context" value="office_modem_inbound"/><variable name="effective_caller_id_number" value="anonymous"/><variable name="effective_caller_id_name" value="Unknown caller"/><variable name="rtp_rewrite_timestamps" value="true"/></variables></user>'
        [void]$validation.SelectSingleNode('/document/section[@name="directory"]/domain/groups/group/users').AppendChild($fragment)
        $parked=''
        if($gateway.destination -eq '9197'){
            $parked='<extension name="modem_local_greeting"><condition field="destination_number" expression="^9197$"/><condition field="${sip_h_X-Office-Modem-Greeting}" expression="^local-v1$"><action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><action application="set" data="park_timeout=45"/><action application="export" data="nolocal:jitterbuffer_msec=60:200"/><action application="answer"/><action application="park"/></condition></extension>'
            $fragment=$validation.CreateDocumentFragment()
            $fragment.InnerXml='<context name="office_modem_menu"><extension name="modem_menu_after_greeting"><condition field="destination_number" expression="^9197$"><action application="start_dtmf"/><action application="sched_hangup" data="+86400 NORMAL_CLEARING"/><action application="ivr" data="office_modem_after_greeting"/></condition></extension></context>'
            [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
            $fragment=$validation.CreateDocumentFragment()
            $fragment.InnerXml='<context name="office_modem_keypad"><extension name="modem_event_keys"><condition field="destination_number" expression="^9197$"><action application="sched_hangup" data="+86400 NORMAL_CLEARING"/><action application="ivr" data="office_modem_after_greeting"/></condition></extension></context>'
            [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
        }
        $fragment=$validation.CreateDocumentFragment()
        $fragment.InnerXml='<context name="office_modem_inbound">'+$parked+'<extension name="modem_selected_destination"><condition field="destination_number" expression="^'+$gateway.destination+'$"><action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><action application="answer"/><action application="start_dtmf"/><action application="export" data="nolocal:jitterbuffer_msec=60:200"/><action application="sleep" data="750"/><action application="transfer" data="'+$gateway.destination+' XML office_lab"/></condition></extension></context>'
        [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
        $xml=$validation.OuterXml
    }
    if($LabState.outgoing -and $LabState.outgoing.enabled){
        if($LabState.outgoing.enabled -isnot [bool] -or $LabState.outgoing.prefix -notmatch '\A[0-9]{1,3}\z'){throw 'Invalid outbound configuration'}
        $allowedAccounts=@($LabState.accounts|Where-Object {$_.allow_outbound -eq $true})
        foreach($account in $allowedAccounts){if($account.extension -notmatch '\A[1-9][0-9]{2,5}\z'){throw 'Invalid outbound identity'}}
        if($allowedAccounts.Count){
            $prefix=[string]$LabState.outgoing.prefix;$auth=($allowedAccounts.extension -join '|')
            $fragment=$validation.CreateDocumentFragment()
            $fragment.InnerXml='<extension name="office_outbound_request"><condition field="destination_number" expression="^'+$prefix+'[0-9]{3,20}$"><action application="transfer" data="${destination_number} XML office_outbound"/></condition></extension>'
            [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_lab"]').AppendChild($fragment)
            $fragment=$validation.CreateDocumentFragment()
            $fragment.InnerXml='<context name="office_outbound"><extension name="authorized_request"><condition field="${sip_auth_username}" expression="^('+$auth+')$"/><condition field="destination_number" expression="^'+$prefix+'([0-9]{3,20})$"><action application="set" data="office_external_number=$1"/><action application="set" data="office_external_request=true"/><action application="set" data="park_timeout=45"/><action application="ring_ready"/><action application="park"/></condition></extension></context>'
            [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
            if($LabState.modem_gateway){
                $fragment=$validation.CreateDocumentFragment()
                $fragment.InnerXml='<extension name="office_outbound_gateway"><condition field="destination_number" expression="^9198$"><action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><action application="set" data="park_timeout=45"/><action application="answer"/><action application="park"/></condition></extension>'
                [void]$validation.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_modem_inbound"]').AppendChild($fragment)
            }
            $xml=$validation.OuterXml
        }
    }
    $validation.LoadXml($xml)
    if($LabState.modem_gateway -and $LabState.fax -and $LabState.fax.enabled){
        $inbound=$validation.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_modem_inbound"]')
        $previous=$inbound.SelectSingleNode('extension[@name="office_outbound_gateway"]');if($previous){[void]$inbound.RemoveChild($previous)}
        if($inbound){
            $fragment=$validation.CreateDocumentFragment()
            $fragment.InnerXml='<extension name="office_outbound_gateway"><condition field="destination_number" expression="^9198$"/><condition field="${sip_h_X-Office-Outgoing-Gateway}" expression="^v1$"><action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><action application="set" data="park_timeout=45"/><action application="answer"/><action application="park"/></condition></extension>'
            [void]$inbound.PrependChild($fragment)
        }
    }
    Add-PbxHistoryConfiguration $validation $LabState
    Add-PbxRingGroups $validation $LabState
    Add-PbxQueues $validation $LabState
    Add-PbxCallFlow $validation $LabState $Root
    Add-PbxBusinessHours $validation $LabState
    Add-PbxCallbackCapture $validation $LabState
    Add-PbxFaxConfiguration $validation $LabState $Root
    Add-PbxCallerIdentity $validation $LabState
    Add-PbxFarewellRouting $validation $LabState
    Add-PbxInternalTransferRouting $validation $LabState
    Add-PbxAnswerEvidence $validation
    Add-PbxClosedEvidence $validation
    $xml=$validation.OuterXml
    [IO.File]::WriteAllText((Join-Path $Root 'conf\freeswitch.xml'),$xml,[Text.UTF8Encoding]::new($false))
    if($ConfigurationOnly){return}
    [IO.File]::WriteAllText((Join-Path $Root 'lab-state.json'),($LabState|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false))
    $rows=($LabState.accounts|ForEach-Object {'<tr><td>'+ $_.extension+'</td><td>'+ $_.extension+'</td><td><code>'+ $_.password+'</code></td></tr>'})-join ''
    $html='<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>اطلاعات اتصال داخلی‌ها</title><style>body{font-family:Tahoma,sans-serif;max-width:950px;margin:40px auto;padding:24px;line-height:2;background:#f8fafc;color:#172554}table{border-collapse:collapse;width:100%;background:white}td,th{padding:12px;border:1px solid #cbd5e1}code,bdi{direction:ltr;unicode-bidi:embed;user-select:all}h1{font-size:24px}</style><h1>حساب‌های تلفن سازمانی</h1><p>آدرس سرور: <bdi>'+ $LabState.bind_address+':'+$LabState.sip_port+'</bdi> — SIP Proxy: <bdi>'+ $LabState.bind_address+':'+$LabState.sip_port+'</bdi> — دامنه: <bdi>'+$LabState.bind_address+'</bdi> — پروتکل: UDP</p><table><tr><th>داخلی</th><th>نام کاربری و شناسه ورود</th><th>رمز اختصاصی</th></tr>'+$rows+'</table><p>هر حساب را در یک نرم‌افزار تلفن SIP روی یک کامپیوتر تنظیم کنید؛ سپس شماره داخلی دیگر را بگیرید. برای تست صدای همان حساب، 9196 را بگیرید.</p><p>این صفحه شامل رمزهاست؛ آن را برای بررسی یا در گزارش ارسال نکنید. حساب هر داخلی را فقط روی دستگاه مجازِ همان شخص یا واحد استفاده کنید.</p></html>'
    [IO.File]::WriteAllText((Join-Path $Root 'accounts.html'),$html,[Text.UTF8Encoding]::new($false))
}
function Add-PbxCallerIdentity([Xml.XmlDocument]$Xml,$State){
    if(-not $State.modem_gateway){return}
    $context=$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_modem_inbound"]');if(-not $context){throw 'Modem gateway context is missing'}
    if($context.SelectSingleNode('extension[@name="modem_caller_identity"]')){return}
    $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<extension name="modem_caller_identity" continue="true"><condition field="${sip_h_X-Office-Caller-Number}" expression="^(\+?[0-9]{3,20})$"><action application="set" data="effective_caller_id_number=$1" inline="true"/><action application="set" data="effective_caller_id_name=$1" inline="true"/><action application="set" data="office_external_number=$1" inline="true"/></condition></extension><extension name="modem_caller_name" continue="true"><condition field="${sip_h_X-Office-Caller-Number}" expression="^\+?[0-9]{3,20}$"/><condition field="${sip_h_X-Office-Caller-Name}" expression="^(.{1,400})$"><action application="set" data="effective_caller_id_name=$1" inline="true"/></condition></extension><extension name="modem_domestic_caller_display" continue="true"><condition field="${office_external_number}" expression="^(?:\+|00)?98([1-9][0-9]{9})$"><action application="set" data="effective_caller_id_number=0$1" inline="true"/></condition></extension>'
    [void]$context.PrependChild($fragment)
    $number=$Xml.SelectSingleNode('/document/section[@name="directory"]/domain/groups/group/users/user[@id="office_modem"]/variables/variable[@name="effective_caller_id_number"]')
    if($number -and $number.GetAttribute('value') -eq 'office_modem'){$number.SetAttribute('value','anonymous')}
}
function Add-PbxHistoryConfiguration([Xml.XmlDocument]$validation,$LabState){
    # Persist only a whitelist of call facts, never complete channel/authentication data.
    $fragment=$validation.CreateDocumentFragment();$fragment.InnerXml='<load module="mod_cdr_csv"/>'
    [void]$validation.SelectSingleNode('/document/section/configuration[@name="modules.conf"]/modules').AppendChild($fragment)
    $cdr=$validation.CreateElement('configuration');$cdr.SetAttribute('name','cdr_csv.conf')
    $cdr.InnerXml='<settings><param name="default-template" value="office"/><param name="master-file-only" value="true"/><param name="legs" value="a"/><param name="debug" value="false"/><param name="rotate-on-hup" value="true"/></settings><templates><template name="office">${uuid}|${office_configuration_revision}|${office_authenticated_extension}|${office_target_extension}|${office_external_number}|${start_epoch}|${end_epoch}|${bridge_epoch}|${hangup_cause}|${office_external_request}|${office_dial_accepted}|${office_gateway_helper}|${office_voicemail_selected}|${office_fax_direction}|${fax_success}|${fax_result_code}|${fax_document_transferred_pages}|${office_fax_job}|${office_device_binding}|${office_transfer_chain}|${bridge_hangup_cause}|${office_callback_number}|${office_closed_hours}|${office_agent_answered}&#10;</template></templates>'
    [void]$validation.SelectSingleNode('/document/section[@name="configuration"]').AppendChild($cdr)
    $revision=[string]$LabState.configuration_revision
    if($revision -and $revision -notmatch '\A[a-f0-9]{64}\z'){throw 'Invalid call ownership revision'}
    foreach($user in $validation.SelectNodes('/document/section[@name="directory"]/domain/groups/group/users/user')){
        $variables=$user.SelectSingleNode('variables')
        foreach($pair in @(@('office_authenticated_extension',$user.GetAttribute('id')),@('office_configuration_revision',$revision),@('office_device_binding',[string]$LabState.device_binding))){
            $variable=$validation.CreateElement('variable');$variable.SetAttribute('name',$pair[0]);$variable.SetAttribute('value',$pair[1]);[void]$variables.AppendChild($variable)
        }
    }
    $condition=$validation.SelectSingleNode('/document/section[@name="dialplan"]/context/extension[@name="known_extensions"]/condition')
    $target=$validation.CreateElement('action');$target.SetAttribute('application','set');$target.SetAttribute('data','office_target_extension=${destination_number}');[void]$condition.PrependChild($target)
    $helper=$validation.SelectSingleNode('/document/section[@name="dialplan"]/context/extension[@name="office_outbound_gateway"]/condition')
    if($helper){$action=$validation.CreateElement('action');$action.SetAttribute('application','set');$action.SetAttribute('data','office_gateway_helper=true');[void]$helper.PrependChild($action)}
}
function Initialize-PbxHistoryConfiguration([string]$Root){
    $state=Read-PbxLabState $Root;$path=Join-Path $Root 'conf/freeswitch.xml'
    $xml=[Xml.XmlDocument]::new();$xml.XmlResolver=$null;$xml.PreserveWhitespace=$true;$xml.Load($path)
    $history=$xml.SelectSingleNode('/document/section/configuration[@name="cdr_csv.conf"]')
    $zones=$xml.SelectSingleNode('/document/section/configuration[@name="timezones.conf"]')
    $causeTemplate=if($history){$history.SelectSingleNode('templates/template[@name="office"]')}else{$null}
    $causeCurrent=$causeTemplate -and $causeTemplate.InnerText.Contains('${office_transfer_chain}|${bridge_hangup_cause}')
    $callbackCurrent=$causeTemplate -and $causeTemplate.InnerText.Trim().EndsWith('|${office_closed_hours}|${office_agent_answered}')
    $identity= -not $state.modem_gateway -or $xml.SelectSingleNode('//context[@name="office_modem_inbound"]/extension[@name="modem_caller_identity"]')
    $waitingRoutes=@($xml.SelectNodes('/document/section[@name="dialplan"]/context/extension[@name="known_extensions" or starts-with(@name,"ring_group_")]/condition'))
    $waitingCurrent=$true
    if($state.call_flow -and $state.call_flow.audio.waiting){
        foreach($condition in $waitingRoutes){
            foreach($name in @('ringback','transfer_ringback','ignore_early_media')){
                $action=$condition.SelectSingleNode('action[@application="set" and starts-with(@data,"'+$name+'=")]')
                $expected=$name+'='+$(if($name -eq 'ignore_early_media'){'true'}else{[string]$state.call_flow.audio.waiting})
                if(-not $action -or $action.GetAttribute('data') -ne $expected){$waitingCurrent=$false}
            }
        }
    }
    $farewellCurrent= -not $state.call_flow -or -not $state.call_flow.audio.farewell -or $xml.SelectSingleNode('//context[@name="office_post_call"]')
    $answerHooksCurrent= -not $xml.SelectSingleNode('//context[@name="office_lab"]/extension/condition/action[@application="bridge" or @application="callcenter"]') -or [bool]$xml.SelectSingleNode('//context[@name="office_lab"]//action[@application="export" and starts-with(@data,"nolocal:api_on_answer=")]')
    $closedCurrent= -not $xml.SelectSingleNode('//context[@name="office_closed"]') -or [bool]$xml.SelectSingleNode('//context[@name="office_closed"]//action[@data="office_closed_hours=true"]')
    $callbackRouteCurrent= -not $state.call_flow.audio.callback_number -or [bool]$xml.SelectSingleNode('//context[@name="office_callback"]/extension[@name="confirmed_callback"]')
    if($history -and $causeCurrent -and $callbackCurrent -and $answerHooksCurrent -and $closedCurrent -and $zones -and $identity -and $waitingCurrent -and $farewellCurrent -and $callbackRouteCurrent){return}
    if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Stop the PBX before enabling call history'}
    $service=Get-Service -Name FreeSWITCH -ErrorAction SilentlyContinue
    if($service -and $service.Status -ne 'Stopped'){throw 'Stop the PBX service before enabling call history'}
    if(-not $history){Add-PbxHistoryConfiguration $xml $state}
    elseif(-not $causeCurrent -or -not $callbackCurrent){
        if(-not $causeTemplate){throw 'Existing CDR template needs review before upgrade'}
        $fields=$causeTemplate.InnerText.TrimEnd([char]10,[char]13).Split('|')
        if($fields.Count -eq 19 -and $fields[18] -eq '${office_device_binding}'){$fields+=@('${office_transfer_chain}','${bridge_hangup_cause}')}
        elseif($fields.Count -eq 20 -and $fields[19] -eq '${office_transfer_chain}'){$fields+=@('${bridge_hangup_cause}')}
        elseif($fields.Count -notin @(21,22) -or -not $causeCurrent){throw 'Existing custom CDR template needs review before upgrade'}
        if($fields.Count -eq 21){$fields+=@('${office_callback_number}')}
        elseif($fields[21] -ne '${office_callback_number}'){throw 'Existing custom CDR template needs review before upgrade'}
        $fields+=@('${office_closed_hours}','${office_agent_answered}')
        $causeTemplate.InnerText=($fields -join '|')+[char]10
    }
    if(-not $zones){$data=[Xml.XmlDocument]::new();$data.XmlResolver=$null;$data.Load((Join-Path $PSScriptRoot 'timezones.conf.xml'));[void]$xml.SelectSingleNode('/document/section[@name="configuration"]').AppendChild($xml.ImportNode($data.DocumentElement,$true))}
    Add-PbxCallerIdentity $xml $state
    if(-not $farewellCurrent){Add-PbxFarewellRouting $xml $state}
    Add-PbxAnswerEvidence $xml
    Add-PbxClosedEvidence $xml
    if(-not $callbackRouteCurrent){
        $oldCallback=$xml.SelectSingleNode('//context[@name="office_callback"]')
        if($oldCallback){[void]$oldCallback.ParentNode.RemoveChild($oldCallback)}
        Add-PbxCallbackCapture $xml $state -ContextOnly:([bool]$oldCallback)
    }
    if(-not $waitingCurrent){foreach($condition in $waitingRoutes){Add-PbxConfiguredWaitingMedia $xml $condition $state.call_flow}}
    $backup=$path+'.before-history-'+[guid]::NewGuid().ToString('N');Copy-Item -LiteralPath $path -Destination $backup
    [IO.File]::WriteAllText($path,$xml.OuterXml,[Text.UTF8Encoding]::new($false))
}
function Assert-PbxCallFlow($Flow,[string[]]$Numbers){
    if(-not $Flow){return}
    if($Flow.unavailable_action -notin @('hangup','operator','voicemail') -or [int]$Flow.ring_seconds -lt 5 -or [int]$Flow.ring_seconds -gt 90 -or [int]$Flow.menu_timeout -lt 3 -or [int]$Flow.menu_timeout -gt 30 -or [int]$Flow.message_seconds -lt 10 -or [int]$Flow.message_seconds -gt 120){throw 'Invalid call-flow bounds'}
    if($Flow.unavailable_action -ne 'hangup' -and $Flow.operator_number -notin $Numbers){throw 'Invalid call-flow operator'}
    if($Flow.voicemail_key -notmatch '\A[0-9]\z' -or $Flow.operator_key -notmatch '\A[0-9]\z' -or $Flow.voicemail_key -eq $Flow.operator_key){throw 'Conflicting call-flow keys'}
    if($Flow.audio -is [Array] -and @($Flow.audio).Count){throw 'Invalid call-flow audio map'}
    foreach($property in @($Flow.audio.PSObject.Properties|Where-Object MemberType -eq 'NoteProperty')){
        if($property.Name -notin @('waiting','no_answer','busy','closed','recording','farewell','fax_ready','callback_number') -or $property.Value.file -ne ($property.Name+'.wav') -or $property.Value.sha256 -notmatch '\A[a-f0-9]{64}\z'){throw 'Invalid call-flow audio asset'}
    }
    if($Flow.unavailable_action -eq 'voicemail' -and (-not $Flow.audio.no_answer -or -not $Flow.audio.recording)){throw 'Voicemail requires caller-choice and recording prompts'}
    if($Flow.business_enabled){
        if($Flow.business_enabled -isnot [bool] -or @($Flow.business_days).Count -lt 1 -or @($Flow.business_days).Count -gt 7 -or @($Flow.business_days|Select-Object -Unique).Count -ne @($Flow.business_days).Count -or $Flow.business_timezone -notmatch '\A[A-Za-z_]+(?:/[A-Za-z0-9_+.-]+)*\z' -or $Flow.business_start -notmatch '\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z' -or $Flow.business_end -notmatch '\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z' -or $Flow.business_start -eq $Flow.business_end -or $Flow.closed_action -notin @('hangup','operator') -or -not $Flow.audio.closed){throw 'Invalid business-hours configuration'}
        foreach($day in $Flow.business_days){if([string]$day -notmatch '\A[1-7]\z'){throw 'Invalid business weekday'}}
        if($Flow.closed_action -eq 'operator' -and $Flow.closed_number -notin $Numbers){throw 'Invalid closed-hours operator'}
    }
}
function Add-PbxCallbackCapture([Xml.XmlDocument]$Xml,$State,[switch]$ContextOnly){
    $asset = $State.call_flow.audio.callback_number
    if (-not $asset) { return }
    if ($asset -match '[\x00-\x1f\x27"]|\$\{') { throw 'Invalid callback prompt path' }
    $prompt = [Security.SecurityElement]::Escape(([string]$asset).Replace('\','/'))
    $dialplan = $Xml.SelectSingleNode('/document/section[@name="dialplan"]')
    $fragment = $Xml.CreateDocumentFragment()
    $farewell = if ($State.call_flow.audio.farewell) {
        $path = [string]$State.call_flow.audio.farewell
        if ($path -match '[\x00-\x1f\x27"]|\$\{') { throw 'Invalid callback farewell path' }
        '<action application="set" data="playback_terminators=none"/><action application="playback" data="'+[Security.SecurityElement]::Escape($path.Replace('\','/'))+'"/>'
    } else { '' }
    $fragment.InnerXml = '<context name="office_callback"><extension name="guard_unanswered"><condition field="destination_number" expression="^unanswered$"/><condition field="${bridge_hangup_cause}" expression="^(?!USER_BUSY$|CALL_REJECTED$).*$"><action application="execute_extension" data="collect XML office_callback"/></condition></extension><extension name="collect_callback"><condition field="destination_number" expression="^collect$"/><condition field="${office_authenticated_extension}" expression="^office_modem$"/><condition field="${office_external_number}" expression="^$"/><condition field="${office_callback_attempted}" expression="^$"><action application="set" data="office_callback_attempted=true"/><action application="answer"/><action application="unset" data="read_terminator_used"/><action application="play_and_get_digits" data="11 12 1 15000 * &apos;'+$prompt+'&apos; silence office_callback_number ^0[1-9][0-9]{9}$ 10000"/><action application="execute_extension" data="confirm XML office_callback"/></condition></extension><extension name="confirmed_callback"><condition field="destination_number" expression="^confirm$"/><condition field="${read_terminator_used}" expression="^\*$"/><condition field="${office_callback_number}" expression="^0[1-9][0-9]{9}$">'+$farewell+'<action application="hangup" data="NORMAL_CLEARING"/></condition></extension><extension name="discard_unconfirmed_callback"><condition field="destination_number" expression="^confirm$"><action application="unset" data="office_callback_number"/></condition></extension></context>'
    [void]$dialplan.AppendChild($fragment)
    if($ContextOnly){return}
    foreach ($xpath in @(
        'context[@name="office_closed"]/extension[@name="closed_message"]/condition',
        'context[@name="office_closed_after_prompt"]/extension/condition',
        'context[@name="office_unavailable"]/extension[@name="no_answer"]/condition'
    )) {
        $condition = $dialplan.SelectSingleNode($xpath)
        if (-not $condition) { continue }
        $action = $Xml.CreateElement('action')
        $action.SetAttribute('application', 'execute_extension')
        $action.SetAttribute('data', $(if ($xpath -like '*office_unavailable*') { 'unanswered XML office_callback' } else { 'collect XML office_callback' }))
        if ($xpath -like '*closed_message*') {
            $announcement = $condition.SelectSingleNode('action[@application="playback"]')
            [void]$condition.InsertAfter($action, $announcement)
        } else {
            [void]$condition.PrependChild($action)
        }
    }
}
function Add-PbxBusinessHours([Xml.XmlDocument]$Xml,$State){
    $flow=$State.call_flow;if(-not $flow -or -not $flow.business_enabled -or -not $State.modem_gateway){return}
    $variables=$Xml.SelectSingleNode('/document/section[@name="directory"]/domain/groups/group/users/user[@id="office_modem"]/variables')
    $zone=$Xml.CreateElement('variable');$zone.SetAttribute('name','timezone');$zone.SetAttribute('value',[string]$flow.business_timezone);[void]$variables.AppendChild($zone)
    $destination=[string]$State.modem_gateway.destination;$days=($flow.business_days -join ',');$window=[string]$flow.business_start+'-'+[string]$flow.business_end
    $inbound=$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_modem_inbound"]')
    $local='<extension name="closed_local_prompt" continue="true"><condition field="destination_number" expression="^'+$destination+'$"/><condition field="${sip_h_X-Office-Modem-Greeting}" expression="^local-v1$"/><condition wday="'+$days+'" time-of-day="'+$window+'"><anti-action application="set" data="office_closed_hours=true"/><anti-action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><anti-action application="set" data="sip_rh_X-Office-Prompt-Role=closed"/><anti-action application="set" data="office_after_greeting=closed"/><anti-action application="set" data="park_timeout=45"/><anti-action application="answer"/><anti-action application="park"/></condition></extension>'
    $direct='<extension name="closed_direct_route" continue="true"><condition field="destination_number" expression="^'+$destination+'$"/><condition wday="'+$days+'" time-of-day="'+$window+'"><anti-action application="transfer" data="'+$destination+' XML office_closed"/></condition></extension>'
    $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml=$local+$direct
    # A private outbound gateway remains reachable independently of office reception hours.
    $outbound=$inbound.SelectSingleNode('extension[@name="office_outbound_gateway"]')
    if($outbound){[void]$inbound.InsertAfter($fragment,$outbound)}else{[void]$inbound.PrependChild($fragment)}
    $end=if($flow.closed_action -eq 'operator'){'<action application="set" data="office_operator_attempted=true"/><action application="transfer" data="'+$flow.closed_number+' XML office_lab"/>'}else{'<action application="hangup"/>'}
    $prompt=[Security.SecurityElement]::Escape([string]$flow.audio.closed)
    $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<context name="office_closed"><extension name="closed_message"><condition><action application="set" data="office_closed_hours=true"/><action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><action application="answer"/><action application="set" data="playback_terminators=none"/><action application="playback" data="'+$prompt+'"/>'+$end+'</condition></extension></context><context name="office_closed_after_prompt"><extension name="closed_local_complete"><condition field="destination_number" expression="^9197$">'+$end+'</condition></extension></context>'
    [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
}
function Assert-PbxFaxConfiguration($Fax,[string[]]$Numbers){
    if(-not $Fax){return}
    if($Fax.enabled -isnot [bool] -or $Fax.auto_detect -isnot [bool] -or $Fax.number -notmatch '\A[1-9][0-9]{2,5}\z' -or $Fax.number -in @('9196','9197','9198') -or [int]$Fax.max_seconds -lt 30 -or [int]$Fax.max_seconds -gt 3600 -or $Fax.ident -notmatch '\A\+?[0-9 ]{0,20}\z' -or $Fax.header -notmatch '\A[\x20-\x7E]{0,50}\z'){throw 'Invalid fax settings'}
    if($Fax.enabled -and $Fax.number -in $Numbers){throw 'Fax number conflicts with a voice extension'}
}
function Add-PbxFaxConfiguration([Xml.XmlDocument]$Xml,$State,[string]$Root){
    $fax=$State.fax;if(-not $fax -or -not $fax.enabled){return}
    if($Root -match '[\r\n"]|\$\{'){throw 'Unsupported fax storage path'}
    $load=$Xml.CreateElement('load');$load.SetAttribute('module','mod_spandsp');[void]$Xml.SelectSingleNode('/document/section/configuration[@name="modules.conf"]/modules').AppendChild($load)
    $file=[Security.SecurityElement]::Escape((Join-Path $Root 'storage/fax-${uuid}.tif').Replace('\','/'))
    # Human-selected fax gets one optional instruction before entering fax media mode.
    # Automatic CNG transfers mark readiness in a private context and skip this speech.
    if($State.call_flow -and $State.call_flow.audio.fax_ready){
        $prompt=[Security.SecurityElement]::Escape([string]$State.call_flow.audio.fax_ready)
        $fragment=$Xml.CreateDocumentFragment()
        $fragment.InnerXml='<extension name="office_fax_ready_prompt"><condition field="destination_number" expression="^'+$fax.number+'$"/><condition field="${office_fax_ready}" expression="^(?!true$).*$"><action application="spandsp_stop_fax_detect"/><action application="answer"/><action application="set" data="playback_terminators=none"/><action application="set" data="office_fax_prompt_played=true"/><action application="playback" data="'+$prompt+'"/><action application="set" data="office_fax_ready=true"/><action application="transfer" data="'+$fax.number+' XML office_lab"/></condition></extension>'
        [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_lab"]').AppendChild($fragment)
    }
    $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<extension name="office_fax_receive"><condition field="destination_number" expression="^'+$fax.number+'$"><action application="set" data="sip_rh_X-Office-Modem-Channel=${uuid}"/><action application="set" data="office_media_mode=fax"/><action application="set" data="office_fax_direction=incoming"/><action application="spandsp_stop_fax_detect"/><action application="set" data="fax_enable_t38=false"/><action application="set" data="fax_use_ecm=true"/><action application="set" data="fax_disable_v17=true"/><action application="set" data="fax_ident='+[Security.SecurityElement]::Escape([string]$fax.ident)+'"/><action application="answer"/><action application="sched_hangup" data="+'+[int]$fax.max_seconds+' NORMAL_CLEARING"/><action application="stop_dtmf"/><action application="playback" data="silence_stream://1000"/><action application="rxfax" data="'+$file+'"/><action application="hangup"/></condition></extension>'
    [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_lab"]').AppendChild($fragment)
    # Only the authenticated private gateway can reach this context through the typed controller.
    $fragment=$Xml.CreateDocumentFragment()
    $fragment.InnerXml='<context name="office_fax_send"><extension name="prepared_fax"><condition field="${sip_auth_username}" expression="^office_modem$"/><condition field="destination_number" expression="^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$"><action application="set" data="office_media_mode=fax"/><action application="set" data="office_fax_direction=outgoing"/><action application="set" data="fax_enable_t38=false"/><action application="set" data="fax_use_ecm=true"/><action application="set" data="fax_disable_v17=true"/><action application="set" data="fax_ident='+[Security.SecurityElement]::Escape([string]$fax.ident)+'"/><action application="sched_hangup" data="+'+[int]$fax.max_seconds+' NORMAL_CLEARING"/><action application="stop_dtmf"/><action application="txfax" data="'+$file+'"/><action application="hangup"/></condition></extension></context>'
    [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
    if($fax.auto_detect){
        $fragment=$Xml.CreateDocumentFragment()
        $fragment.InnerXml='<context name="office_fax_auto"><extension name="detected_fax"><condition field="destination_number" expression="^'+$fax.number+'$"><action application="set" data="office_fax_ready=true"/><action application="transfer" data="'+$fax.number+' XML office_lab"/></condition></extension></context>'
        [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
        # The detector is scoped to authenticated modem calls; ordinary internal calls are unchanged.
        foreach($condition in $Xml.SelectNodes('/document/section[@name="dialplan"]/context[@name="office_modem_inbound"]/extension[@name="modem_selected_destination"]/condition | /document/section[@name="dialplan"]/context[@name="office_modem_menu" or @name="office_modem_keypad"]/extension/condition')){
            $action=$Xml.CreateElement('action');$action.SetAttribute('application','spandsp_start_fax_detect');$action.SetAttribute('data',("transfer '"+$fax.number+" XML office_fax_auto' 30 cng"));$answer=$condition.SelectSingleNode('action[@application="answer"]');if($answer){[void]$condition.InsertAfter($action,$answer)}else{[void]$condition.PrependChild($action)}
        }
    }
}
function Add-PbxQueues([Xml.XmlDocument]$Xml,$State){
    $groups=@($State.accounts|Where-Object ring_strategy -eq 'queue');if(-not $groups.Count){return}
    $configuration=$Xml.SelectSingleNode('/document/section[@name="configuration"]');$modules=$configuration.SelectSingleNode('configuration[@name="modules.conf"]/modules')
    $load=$Xml.CreateElement('load');$load.SetAttribute('module','mod_callcenter');[void]$modules.AppendChild($load)
    $config=$Xml.CreateElement('configuration');$config.SetAttribute('name','callcenter.conf');$config.InnerXml='<settings/><queues/><agents/><tiers/>'
    $seen=[Collections.Generic.HashSet[string]]::new();$seconds=if($State.call_flow){[int]$State.call_flow.ring_seconds}else{30}
    $sound=if($State.call_flow -and $State.call_flow.audio.waiting){[string]$State.call_flow.audio.waiting}else{'tone_stream://%(1000,4000,425)'}
    foreach($group in $groups){
        $wait=if($group.queue_wait_seconds){[int]$group.queue_wait_seconds}else{120}
        $hash=[Security.Cryptography.SHA256]::Create();try{$suffix=([BitConverter]::ToString($hash.ComputeHash([Text.Encoding]::UTF8.GetBytes(($group.ring_members -join ',')+'|'+$seconds+'|'+$wait+'|'+$sound)))).Replace('-','').Substring(0,16).ToLowerInvariant()}finally{$hash.Dispose()}
        # Changed membership gets a distinct queue; stale persisted tiers can never ring removed members.
        $name='office_queue_'+$group.extension+'_'+$suffix;$queue=$Xml.CreateElement('queue');$queue.SetAttribute('name',$name)
        foreach($pair in @(@('strategy','longest-idle-agent'),@('moh-sound',$sound),@('max-wait-time',[string]$wait),@('max-wait-time-with-no-agent',[string]$wait),@('max-wait-time-with-no-agent-time-reached','0'),@('tier-rules-apply','false'),@('abandoned-resume-allowed','false'),@('discard-abandoned-after','0'))){$param=$Xml.CreateElement('param');$param.SetAttribute('name',$pair[0]);$param.SetAttribute('value',$pair[1]);[void]$queue.AppendChild($param)}
        [void]$config.SelectSingleNode('queues').AppendChild($queue);$position=0
        foreach($member in $group.ring_members){
            $agentName='office_agent_'+$member
            if($seen.Add($agentName)){$agent=$Xml.CreateElement('agent');foreach($pair in @(@('name',$agentName),@('type','callback'),@('contact',('[leg_timeout='+$seconds+']user/'+$member+'@'+$State.bind_address)),@('status','Available'),@('max-no-answer','0'),@('wrap-up-time','0'),@('reject-delay-time','3'),@('busy-delay-time','3'),@('no-answer-delay-time','3'))){$agent.SetAttribute($pair[0],$pair[1])};[void]$config.SelectSingleNode('agents').AppendChild($agent)}
            $tier=$Xml.CreateElement('tier');$tier.SetAttribute('agent',$agentName);$tier.SetAttribute('queue',$name);$tier.SetAttribute('level','1');$tier.SetAttribute('position',[string](++$position));[void]$config.SelectSingleNode('tiers').AppendChild($tier)
        }
        $failure=if($State.call_flow -and ($State.call_flow.unavailable_action -ne 'hangup' -or $State.call_flow.audio.busy -or $State.call_flow.audio.no_answer -or $State.call_flow.audio.callback_number)){'<action application="transfer" data="'+$group.extension+' XML office_unavailable"/>'}else{'<action application="hangup"/>'}
        $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<extension name="queue_'+$group.extension+'"><condition field="destination_number" expression="^'+$group.extension+'$"><action application="set" data="office_target_extension='+$group.extension+'"/><action application="set" data="hangup_after_bridge=true"/><action application="answer"/><action application="callcenter" data="'+$name+'"/>'+$failure+'</condition></extension>'
        [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_lab"]').PrependChild($fragment)
    }
    [void]$configuration.AppendChild($config)
}
function Add-PbxRingGroups([Xml.XmlDocument]$Xml,$State){
    $context=$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_lab"]')
    $seconds=if($State.call_flow){[int]$State.call_flow.ring_seconds}else{30}
    $ringback=if($State.call_flow -and $State.call_flow.audio.waiting){[Security.SecurityElement]::Escape([string]$State.call_flow.audio.waiting)}else{'%(1000,4000,425)'}
    foreach($group in @($State.accounts|Where-Object {$_.ring_strategy -in @('simultaneous','sequential')})){
        $separator=if($group.ring_strategy -eq 'simultaneous'){','}else{'|'}
        $dial=(@($group.ring_members|ForEach-Object {'user/'+$_+'@'+$State.bind_address}) -join $separator)
        $failure=if($State.call_flow -and ($State.call_flow.unavailable_action -ne 'hangup' -or $State.call_flow.audio.busy -or $State.call_flow.audio.no_answer -or $State.call_flow.audio.callback_number)){'<action application="transfer" data="'+$group.extension+' XML office_unavailable"/>'}else{'<action application="hangup"/>'}
        $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<extension name="ring_group_'+$group.extension+'"><condition field="destination_number" expression="^'+$group.extension+'$"><action application="set" data="office_target_extension='+$group.extension+'"/><action application="set" data="hangup_after_bridge=true"/><action application="set" data="call_timeout='+$seconds+'"/><action application="set" data="transfer_ringback='+$ringback+'"/><action application="set" data="continue_on_fail=USER_BUSY,NO_ANSWER,NO_USER_RESPONSE,USER_NOT_REGISTERED,NORMAL_TEMPORARY_FAILURE,SUBSCRIBER_ABSENT,CALL_REJECTED"/><action application="bridge" data="'+$dial+'"/>'+$failure+'</condition></extension>'
        Add-PbxConfiguredWaitingMedia $Xml ($fragment.SelectSingleNode('extension/condition')) $State.call_flow
        [void]$context.PrependChild($fragment)
    }
}
function Add-PbxConfiguredWaitingMedia([Xml.XmlDocument]$Xml,$Condition,$Flow){
    if(-not $Flow -or -not $Flow.audio.waiting){return}
    foreach($name in @('ringback','transfer_ringback','ignore_early_media')){
        $action=$Condition.SelectSingleNode('action[@application="set" and starts-with(@data,"'+$name+'=")]')
        if(-not $action){$action=$Xml.CreateElement('action');$action.SetAttribute('application','set');[void]$Condition.PrependChild($action)}
        $value=if($name -eq 'ignore_early_media'){'true'}else{[string]$Flow.audio.waiting}
        $action.SetAttribute('data',($name+'='+$value))
    }
}
# Controlled internal feature code: keep SIP REFER disabled, including off-box attended REFER.
function Add-PbxInternalTransferRouting([Xml.XmlDocument]$Xml,$State){
 $numbers=(@($State.accounts.extension)|ForEach-Object {[regex]::Escape([string]$_)}) -join '|'
 if(-not $numbers){return}
 $context=$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context[@name="office_lab"]')
 $fragment=$Xml.CreateDocumentFragment()
 $fragment.InnerXml='<extension name="internal_transfer_seed" continue="true"><condition field="destination_number" expression="^('+$numbers+')$"/><condition field="${office_transfer_chain}" expression="^$"><action application="set" data="office_transfer_chain=${destination_number}" inline="true"/></condition></extension><extension name="internal_transfer_binding" continue="true"><condition field="destination_number" expression="^('+$numbers+')$"/><condition field="${office_authenticated_extension}" expression="^('+$numbers+')$"><action application="export" data="office_transfer_chain=${office_transfer_chain}"/><action application="bind_meta_app" data="2 ab s execute_extension::office_transfer_collect XML office_transfer_features"/><anti-action application="export" data="office_transfer_chain=${office_transfer_chain}"/><anti-action application="bind_meta_app" data="2 b s execute_extension::office_transfer_collect XML office_transfer_features"/></condition></extension>'
 [void]$context.PrependChild($fragment)
 $fragment=$Xml.CreateDocumentFragment()
 $fragment.InnerXml='<context name="office_transfer_features"><extension name="collect"><condition field="destination_number" expression="^office_transfer_collect$"><action application="set" data="office_transfer_target="/><action application="read" data="3 6 tone_stream://%(300,0,350,440) office_transfer_target 8000 #"/><action application="execute_extension" data="office_transfer_validate XML office_transfer_features"/></condition></extension><extension name="validate"><condition field="destination_number" expression="^office_transfer_validate$"/><condition field="${bridge_uuid}" expression="^[a-f0-9-]{36}$"/><condition field="${office_transfer_chain}" expression="^[1-9][0-9]{2,5}(;[1-9][0-9]{2,5}){0,8}$"/><condition field="${office_transfer_target}" expression="^('+$numbers+')$"><action application="set" data="office_transfer_saved=${uuid_setvar(${bridge_uuid} office_transfer_chain ${office_transfer_chain};${office_transfer_target})}"/><action application="transfer" data="-bleg ${office_transfer_target} XML office_internal_transfer"/><anti-action application="playback" data="tone_stream://%(150,100,480,620);loops=2"/></condition></extension></context><context name="office_internal_transfer"><extension name="allowed"><condition field="destination_number" expression="^('+$numbers+')$"><action application="transfer" data="${destination_number} XML office_lab"/></condition></extension><extension name="reject"><condition><action application="hangup" data="CALL_REJECTED"/></condition></extension></context>'
 [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
}
function Add-PbxClosedEvidence([Xml.XmlDocument]$Xml){
    foreach($route in @($Xml.SelectNodes('//context[@name="office_closed"]/extension[@name="closed_message"]/condition | //context[@name="office_modem_inbound"]/extension[@name="closed_local_prompt"]/condition'))){
        if($route.SelectSingleNode('*[@application="set" and @data="office_closed_hours=true"]')){continue}
        $local=$route.ParentNode.GetAttribute('name') -eq 'closed_local_prompt'
        $action=$Xml.CreateElement($(if($local){'anti-action'}else{'action'}));$action.SetAttribute('application','set');$action.SetAttribute('data','office_closed_hours=true');[void]$route.PrependChild($action)
    }
}
function Add-PbxAnswerEvidence([Xml.XmlDocument]$Xml){
    foreach($bridge in @($Xml.SelectNodes('/document/section[@name="dialplan"]/context[@name="office_lab"]/extension/condition/action[@application="bridge" or @application="callcenter"]'))){
        $condition=$bridge.ParentNode
        if($condition.SelectSingleNode('action[@application="export" and starts-with(@data,"nolocal:api_on_answer=")]')){continue}
        $hook=$Xml.CreateElement("action");$hook.SetAttribute("application","export");$hook.SetAttribute("data",'nolocal:api_on_answer=uuid_setvar ${uuid} office_agent_answered true');[void]$condition.InsertBefore($hook,$bridge)
    }
}
function Add-PbxFarewellRouting([Xml.XmlDocument]$Xml,$State){
    if(-not $State.call_flow -or -not $State.call_flow.audio.farewell -or $Xml.SelectSingleNode('//context[@name="office_post_call"]')){return}
    $prompt=[Security.SecurityElement]::Escape([string]$State.call_flow.audio.farewell)
    foreach($condition in $Xml.SelectNodes('//context[@name="office_lab"]/extension[@name="known_extensions" or starts-with(@name,"ring_group_") or starts-with(@name,"queue_")]/condition')){
        $bridge=$condition.SelectSingleNode('action[@application="bridge" or @application="callcenter"]');if(-not $bridge){continue}
        $hangup=$condition.SelectSingleNode('action[@application="set" and @data="hangup_after_bridge=true"]');if($hangup){$hangup.SetAttribute('data','hangup_after_bridge=false')}
        foreach($tail in @($condition.SelectNodes('action[@application="hangup" or (@application="transfer" and contains(@data,"office_unavailable"))]'))){[void]$condition.RemoveChild($tail)}
        $after=$Xml.CreateElement('action');$after.SetAttribute('application','transfer');$after.SetAttribute('data','${office_target_extension} XML office_post_call');[void]$condition.AppendChild($after)
    }
    $failure=if($Xml.SelectSingleNode('//context[@name="office_unavailable"]')){'<action application="transfer" data="${destination_number} XML office_unavailable"/>'}else{'<action application="hangup"/>'}
    $fragment=$Xml.CreateDocumentFragment()
    $fragment.InnerXml='<context name="office_post_call"><extension name="external_farewell"><condition field="${office_authenticated_extension}" expression="^office_modem$"/><condition field="${bridge_hangup_cause}" expression="^NORMAL_CLEARING$"><action application="set" data="playback_terminators=none"/><action application="playback" data="'+$prompt+'"/><action application="hangup"/></condition></extension><extension name="answered_internal"><condition field="${bridge_hangup_cause}" expression="^NORMAL_CLEARING$"><action application="hangup"/></condition></extension><extension name="unanswered"><condition>'+ $failure +'</condition></extension></context>'
    [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
}
function Add-PbxCallFlow([Xml.XmlDocument]$Xml,$State,[string]$Root){
    $flow=$State.call_flow;if(-not $flow){return}
    $condition=$Xml.SelectSingleNode('/document/section[@name="dialplan"]/context/extension[@name="known_extensions"]/condition')
    $condition.SelectSingleNode('action[@data="call_timeout=30"]').SetAttribute('data',('call_timeout='+[int]$flow.ring_seconds))
    Add-PbxConfiguredWaitingMedia $Xml $condition $flow
    if($flow.unavailable_action -eq 'hangup' -and -not $flow.audio.busy -and -not $flow.audio.no_answer -and -not $flow.audio.callback_number){return}
    $action=$Xml.CreateElement('action');$action.SetAttribute('application','set');$action.SetAttribute('data','continue_on_fail=USER_BUSY,NO_ANSWER,NO_USER_RESPONSE,USER_NOT_REGISTERED,NORMAL_TEMPORARY_FAILURE,SUBSCRIBER_ABSENT,CALL_REJECTED');[void]$condition.PrependChild($action)
    $action=$Xml.CreateElement('action');$action.SetAttribute('application','transfer');$action.SetAttribute('data','${office_target_extension} XML office_unavailable');[void]$condition.AppendChild($action)
    $fallback='<extension name="prevent_operator_loop"><condition field="${office_operator_attempted}" expression="^true$"><action application="hangup"/></condition></extension>'
    $operator='<action application="set" data="office_operator_attempted=true"/><action application="transfer" data="'+$flow.operator_number+' XML office_lab"/>'
    if($flow.unavailable_action -eq 'operator'){$unavailable=$operator}elseif($flow.unavailable_action -eq 'voicemail'){
        $prompt=[Security.SecurityElement]::Escape([string]$flow.audio.no_answer)
        $unavailable='<action application="answer"/><action application="ivr" data="office_unavailable_menu"/>'
        $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<configuration name="office_mailbox_ivr.conf"><menus/></configuration>'
        # Menus belong to the existing ivr.conf (create it when no initial IVR is enabled).
        $ivr=$Xml.SelectSingleNode('/document/section/configuration[@name="ivr.conf"]')
        if(-not $ivr){$ivr=$Xml.CreateElement('configuration');$ivr.SetAttribute('name','ivr.conf');$menus=$Xml.CreateElement('menus');[void]$ivr.AppendChild($menus);[void]$Xml.SelectSingleNode('/document/section[@name="configuration"]').AppendChild($ivr)}
        $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<menu name="office_unavailable_menu" greet-long="'+$prompt+'" greet-short="'+$prompt+'" timeout="'+([int]$flow.menu_timeout*1000)+'" inter-digit-timeout="1000" digit-len="1" max-failures="2" max-timeouts="1"><entry action="menu-exec-app" digits="'+$flow.voicemail_key+'" param="transfer ${office_target_extension} XML office_record_message"/><entry action="menu-exec-app" digits="'+$flow.operator_key+'" param="transfer '+$flow.operator_number+' XML office_operator"/></menu>'
        [void]$ivr.SelectSingleNode('menus').AppendChild($fragment)
        if($Root -match '[\r\n"]|\$\{'){throw 'Unsupported recording storage path'}
        $recording=[Security.SecurityElement]::Escape([string]$flow.audio.recording)
        $path=[Security.SecurityElement]::Escape((Join-Path $Root 'recordings/voicemail-${uuid}.wav').Replace('\','/'))
        $farewell=if($flow.audio.farewell){'<action application="set" data="playback_terminators=none"/><action application="playback" data="'+[Security.SecurityElement]::Escape([string]$flow.audio.farewell)+'"/>'}else{''}
        $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<context name="office_record_message"><extension name="record_only_after_choice"><condition field="destination_number" expression="^([1-9][0-9]{2,5})$"><action application="answer"/><action application="set" data="playback_terminators=none"/><action application="playback" data="'+$recording+'"/><action application="playback" data="tone_stream://%(250,0,1000)"/><action application="set" data="office_voicemail_selected=true"/><action application="set" data="playback_terminators=#"/><action application="record" data="&apos;'+$path+'&apos; '+[int]$flow.message_seconds+' 200 5"/>'+$farewell+'<action application="hangup"/></condition></extension></context>'
        [void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
        $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<context name="office_operator"><extension name="selected_operator"><condition field="destination_number" expression="^'+$flow.operator_number+'$">'+$operator+'</condition></extension></context>';[void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
    }else{
        $unavailable=if($flow.audio.no_answer){'<action application="answer"/><action application="set" data="playback_terminators=none"/><action application="playback" data="'+[Security.SecurityElement]::Escape([string]$flow.audio.no_answer)+'"/>'}else{''}
    }
    $busy=''
    if($flow.audio.busy){
        $busy='<extension name="busy_notice" continue="'+$(if($flow.unavailable_action -eq 'hangup'){'false'}else{'true'})+'"><condition field="${bridge_hangup_cause}" expression="^(USER_BUSY|CALL_REJECTED)$"><action application="answer"/><action application="set" data="playback_terminators=none"/><action application="playback" data="'+[Security.SecurityElement]::Escape([string]$flow.audio.busy)+'"/>'+$(if($flow.unavailable_action -eq 'hangup'){'<action application="hangup"/>'}else{''})+'</condition></extension>'
    }
    $fragment=$Xml.CreateDocumentFragment();$fragment.InnerXml='<context name="office_unavailable">'+$fallback+$busy+'<extension name="no_answer"><condition field="destination_number" expression="^([1-9][0-9]{2,5})$">'+$unavailable+'<action application="hangup"/></condition></extension></context>';[void]$Xml.SelectSingleNode('/document/section[@name="dialplan"]').AppendChild($fragment)
}
function New-PbxLabProfile {
    param([string]$Root,[string]$BindAddress,[string[]]$Extensions=@('1001','1002'),[int]$SipPort=5160,[int]$EslPort=18021)
    $ip=$null
    if(-not [Net.IPAddress]::TryParse($BindAddress,[ref]$ip) -or $ip.AddressFamily -ne [Net.Sockets.AddressFamily]::InterNetwork){throw 'Select an IPv4 LAN address'}
    $octets=$ip.GetAddressBytes();if(-not ($octets[0] -eq 10 -or $octets[0] -eq 127 -or ($octets[0] -eq 192 -and $octets[1] -eq 168) -or ($octets[0] -eq 172 -and $octets[1] -ge 16 -and $octets[1] -le 31))){throw 'This lab requires a private LAN or loopback address'}
    if($SipPort -lt 1024 -or $SipPort -gt 65535 -or $EslPort -lt 1024 -or $EslPort -gt 65535 -or $SipPort -eq $EslPort -or ($SipPort -ge 17000 -and $SipPort -le 17199) -or ($EslPort -ge 17000 -and $EslPort -le 17199)){throw 'Invalid or overlapping lab ports'}
    if(-not $Extensions.Count -or $Extensions.Count -gt 1000 -or @($Extensions|Select-Object -Unique).Count -ne $Extensions.Count){throw 'Provide unique extensions'}
    foreach($number in $Extensions){if($number -notmatch '\A[1-9][0-9]{2,5}\z' -or $number -in @('9196','9197')){throw 'Extensions must be 3-6 digits; 9196 is reserved for echo testing'}}
    if(Test-Path -LiteralPath $Root){throw 'Profile already exists; existing credentials/configuration will not be overwritten'}
    [void][IO.Directory]::CreateDirectory($Root)
    $acl=New-Object Security.AccessControl.DirectorySecurity
    $sid=[Security.Principal.WindowsIdentity]::GetCurrent().User
    $acl.SetOwner($sid);$acl.SetAccessRuleProtection($true,$false)
    foreach($identity in @($sid,(New-Object Security.Principal.SecurityIdentifier('S-1-5-18')))){$rule=New-Object Security.AccessControl.FileSystemAccessRule($identity,'FullControl','ContainerInherit,ObjectInherit','None','Allow');[void]$acl.AddAccessRule($rule)}
    Set-Acl -LiteralPath $Root -AclObject $acl
    foreach($name in @('conf','log','db','run','cache','temp','storage','recordings','scripts','sounds','certs','grammar','htdocs')){[void][IO.Directory]::CreateDirectory((Join-Path $Root $name))}
    $state=[pscustomobject]@{report_type='office_pbx_lab';schema_version=1;profile_id=[Guid]::NewGuid().ToString('N');bind_address=$ip.ToString();sip_port=$SipPort;esl_port=$EslPort;esl_secret=(New-LabSecret);accounts=@($Extensions|ForEach-Object {[pscustomobject]@{extension=$_;password=(New-LabSecret)}})}
    Write-LabConfiguration $Root $state
    return $state
}
function Read-EslFrame($Stream){
    $bytes=New-Object 'Collections.Generic.List[byte]'
    while($true){$value=$Stream.ReadByte();if($value -lt 0){throw 'ESL connection closed'};[void]$bytes.Add([byte]$value);if($bytes.Count -gt 16384){throw 'ESL header too large'};$text=[Text.Encoding]::ASCII.GetString($bytes.ToArray()).Replace("`r",'');if($text.EndsWith("`n`n")){break}}
    $headers=@{};foreach($line in $text.Trim().Split("`n")){if($line -match '^([^:]+):\s*(.*)$'){$headers[$matches[1].ToLowerInvariant()]=$matches[2]}}
    $length=0;if($headers.ContainsKey('content-length')){if(-not [int]::TryParse($headers['content-length'],[ref]$length) -or $length -lt 0 -or $length -gt 1048576){throw 'Invalid ESL body length'}}
    $body=New-Object byte[] $length;$offset=0;while($offset -lt $length){$read=$Stream.Read($body,$offset,$length-$offset);if($read -le 0){throw 'Truncated ESL body'};$offset+=$read}
    return @{headers=$headers;body=[Text.Encoding]::UTF8.GetString($body)}
}
function Invoke-PbxLabCommand($LabState,[string]$Command){
    if($Command -notin @('status','sofia status profile office_lab','sofia status profile office_lab reg','show calls as json','show channels as json','show registrations as json','shutdown','fsctl shutdown elegant')){throw 'Command is not allowed by the lab controller'}
    $client=New-Object Net.Sockets.TcpClient
    try{$pending=$client.BeginConnect('127.0.0.1',[int]$LabState.esl_port,$null,$null);try{if(-not $pending.AsyncWaitHandle.WaitOne(2000)){throw 'ESL connect timeout'};$client.EndConnect($pending)}finally{$pending.AsyncWaitHandle.Close()};$stream=$client.GetStream();$stream.ReadTimeout=3000;$stream.WriteTimeout=3000
        $frame=Read-EslFrame $stream;if($frame.headers['content-type'] -ne 'auth/request'){throw 'Unexpected ESL greeting'}
        $data=[Text.Encoding]::ASCII.GetBytes('auth '+$LabState.esl_secret+"`n`n");$stream.Write($data,0,$data.Length)
        $frame=Read-EslFrame $stream;if($frame.headers['reply-text'] -notmatch '^\+OK accepted'){throw 'ESL authentication rejected'}
        $data=[Text.Encoding]::ASCII.GetBytes('api '+$Command+"`n`n");$stream.Write($data,0,$data.Length);$frame=Read-EslFrame $stream;return $frame.body
    }finally{$client.Close()}
}
function Get-PbxLabArguments([string]$Root,[string]$EngineDirectory){
    $items=@('-nonat','-nonatmap','-np','-base',('"'+$Root+'"'),'-mod',('"'+(Join-Path $EngineDirectory 'mod')+'"'))
    foreach($name in @('conf','log','db','run','cache','temp','storage','recordings','scripts','sounds','certs','grammar','htdocs')){$items+=@('-'+$name,('"'+(Join-Path $Root $name)+'"'))}
    return ($items -join ' ')
}
function Get-PbxLabLocalAddress([string]$Preferred){
    $addresses=@(Get-NetIPAddress -AddressFamily IPv4 -AddressState Preferred | Where-Object {$_.IPAddress -match '^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)' -and -not $_.SkipAsSource})
    if($Preferred -and @($addresses|Where-Object IPAddress -eq $Preferred).Count){return $Preferred}
    if($Preferred){
        $configured=@(Get-NetIPAddress -AddressFamily IPv4 -IPAddress $Preferred -ErrorAction SilentlyContinue)
        if(@($configured|Where-Object AddressState -eq 'Duplicate').Count){throw ('Configured PBX IPv4 address '+$Preferred+' is duplicate on the LAN. Resolve the address conflict; settings and extension passwords were preserved.')}
    }
    $unique=@($addresses.IPAddress|Select-Object -Unique)
    if($unique.Count -eq 1){return $unique[0]}
    $gatewayInterfaces=@(Get-NetIPConfiguration|Where-Object {$_.IPv4DefaultGateway}|ForEach-Object {$_.InterfaceIndex})
    $primary=@($addresses|Where-Object {$_.InterfaceIndex -in $gatewayInterfaces}|Select-Object -ExpandProperty IPAddress -Unique)
    if($primary.Count -eq 1){return $primary[0]}
    throw 'Cannot choose a unique LAN IPv4 address. Check active network adapters; no settings were changed.'
}
function Sync-PbxLabAddress([string]$Root){
    if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Stop the PBX lab before updating its network address.'}
    $service=Get-Service -Name FreeSWITCH -ErrorAction SilentlyContinue
    if($service -and $service.Status -ne 'Stopped'){throw 'Stop the PBX service before updating lab settings.'}
    $state=Read-PbxLabState $Root
    # Retain loopback-only developer tests; normal lab profiles follow a real LAN adapter.
    if($state.bind_address -eq '127.0.0.1'){return $state}
    $address=Get-PbxLabLocalAddress $state.bind_address
    if($address -ne $state.bind_address){
        $state.bind_address=$address
        Write-LabConfiguration $Root $state
        Write-Host ('Lab network address updated: '+$address+'. Existing extension passwords were preserved.')
    }
    return $state
}
function Assert-PbxOfficeConfiguration($Configuration){
    if($Configuration.type -ne 'office_telephony_configuration' -or $Configuration.schema_version -ne 1){throw 'Unsupported office configuration'}
    $extensions=@($Configuration.extensions)
    if($extensions.Count -lt 1 -or $extensions.Count -gt 1000 -or @($extensions.number|Select-Object -Unique).Count -ne $extensions.Count){throw 'Invalid extension list'}
    foreach($extension in $extensions){if($extension.number -notmatch '\A[1-9][0-9]{2,5}\z' -or $extension.number -in @('9196','9197')){throw 'Invalid or reserved extension number'}}
    foreach($extension in $extensions){if($null -ne $extension.allow_outbound -and $extension.allow_outbound -isnot [bool]){throw 'Outbound permission must be boolean'}}
    foreach($extension in $extensions){
        $strategy=if($extension.ring_strategy){[string]$extension.ring_strategy}else{'single'}
        if($strategy -notin @('single','simultaneous','sequential','queue')){throw 'Invalid ring strategy'}
        if($strategy -ne 'single'){
            $members=@($extension.ring_members)
            if($members.Count -lt 1 -or $members.Count -gt 10 -or @($members|Select-Object -Unique).Count -ne $members.Count){throw 'Invalid ring group members'}
            foreach($member in $members){$target=@($extensions|Where-Object number -eq $member);if($member -eq $extension.number -or $target.Count -ne 1 -or ($target[0].ring_strategy -and $target[0].ring_strategy -ne 'single')){throw 'Nested, missing or recursive ring group member'}}
            if($strategy -eq 'queue' -and $null -ne $extension.queue_wait_seconds -and ([int]$extension.queue_wait_seconds -lt 5 -or [int]$extension.queue_wait_seconds -gt 600)){throw 'Invalid queue wait limit'}
        }
    }
    Assert-PbxFaxConfiguration $Configuration.fax $extensions.number
    if($Configuration.outgoing){
        if($Configuration.outgoing.enabled -isnot [bool] -or $Configuration.outgoing.prefix -notmatch '\A[0-9]{1,3}\z'){throw 'Invalid outbound configuration'}
    }
    $ivr=$Configuration.ivr
    if($ivr.enabled -isnot [bool] -or [int]$ivr.timeout_seconds -lt 3 -or [int]$ivr.timeout_seconds -gt 30 -or [int]$ivr.retries -lt 1 -or [int]$ivr.retries -gt 3){throw 'Invalid IVR settings'}
    if(@($ivr.choices).Count -gt 10 -or @($ivr.choices.digit|Select-Object -Unique).Count -ne @($ivr.choices).Count){throw 'Invalid IVR choices'}
    $destinations=@($extensions.number);if($Configuration.fax -and $Configuration.fax.enabled){$destinations+=[string]$Configuration.fax.number}
    foreach($choice in @($ivr.choices)){if($choice.digit -notmatch '\A[0-9]\z' -or $choice.number -notin $destinations){throw 'Invalid IVR destination'}}
    if($ivr.enabled -and $ivr.operator_number -notin $extensions.number){throw 'Invalid operator destination'}
    if($ivr.no_input_action -and $ivr.no_input_action -notin @('repeat','transfer','legacy')){throw 'Invalid no-input action'}
    if($ivr.enabled -and $ivr.no_input_action -eq 'transfer' -and $ivr.no_input_number -notin $extensions.number){throw 'Invalid no-input destination'}
    if($ivr.audio_file -and $ivr.audio_file -ne 'greeting.wav'){throw 'Invalid prompt path'}
    if($ivr.enabled -and -not $ivr.audio_file){throw 'IVR requires a prompt'}
    Assert-PbxCallFlow $Configuration.call_flow $extensions.number
}
function Import-PbxOfficeConfiguration([string]$Root,$Configuration,[string]$SourceDirectory,[string]$Revision,[string]$DeviceBinding){
    if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Stop the PBX lab before applying office settings.'}
    $service=Get-Service -Name FreeSWITCH -ErrorAction SilentlyContinue
    if($service -and $service.Status -ne 'Stopped'){throw 'The Windows PBX service is active.'}
    Assert-PbxOfficeConfiguration $Configuration
    if($Revision -and $Revision -notmatch '\A[a-f0-9]{64}\z'){throw 'Invalid call ownership revision'}
    if($DeviceBinding -and $DeviceBinding -notmatch '\A[a-f0-9]{64}\z'){throw 'Invalid device ownership binding'}
    $extensions=@($Configuration.extensions);$ivr=$Configuration.ivr
    $scratch=$null;$newPrompt=$null;$backup=$null;$created=$false;$newFlowFiles=@()
    try {
        if($ivr.audio_file){
            if(-not ('OfficePromptWave' -as [type])){Add-Type -Path (Join-Path $PSScriptRoot 'Normalize-Prompt.cs')}
            $scratch=[IO.Path]::GetTempFileName()
            [OfficePromptWave]::Convert((Join-Path $SourceDirectory 'greeting.wav'),$scratch)
        }
        if(Test-Path -LiteralPath (Join-Path $Root 'lab-state.json')){$state=Read-PbxLabState $Root}else{$state=New-PbxLabProfile -Root $Root -BindAddress (Get-PbxLabLocalAddress) -Extensions $extensions.number;$created=$true}
        $backup=Join-Path $Root ('backup-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($backup)
        foreach($name in @('lab-state.json','accounts.html','conf/freeswitch.xml')){Copy-Item -LiteralPath (Join-Path $Root $name) -Destination (Join-Path $backup ([IO.Path]::GetFileName($name)))}
        $accounts=@();foreach($extension in $extensions){$existing=@($state.accounts|Where-Object extension -eq $extension.number);$password=if($existing.Count){$existing[0].password}else{New-LabSecret};$accounts+=[pscustomobject]@{extension=$extension.number;label=[string]$extension.label;caller_display_name=[string]$extension.caller_display_name;allow_outbound=($extension.allow_outbound -eq $true);password=$password;ring_strategy=$(if($extension.ring_strategy){[string]$extension.ring_strategy}else{'single'});ring_members=@($extension.ring_members|Where-Object {$_});queue_wait_seconds=$(if($null -ne $extension.queue_wait_seconds){[int]$extension.queue_wait_seconds}else{120})}}
        $state.accounts=$accounts
        $state|Add-Member -NotePropertyName configuration_revision -NotePropertyValue $Revision -Force
        $state|Add-Member -NotePropertyName device_binding -NotePropertyValue $DeviceBinding -Force
        if($Configuration.fax){$state|Add-Member -NotePropertyName fax -NotePropertyValue $Configuration.fax -Force}
        if($Configuration.call_flow){
            $flow=$Configuration.call_flow|ConvertTo-Json -Depth 12|ConvertFrom-Json
            $audio=[pscustomobject]@{}
            foreach($asset in @($flow.audio.PSObject.Properties|Where-Object MemberType -eq 'NoteProperty')){
                $source=Join-Path $SourceDirectory $asset.Value.file
                if(-not(Test-Path -LiteralPath $source) -or (Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash.ToLowerInvariant() -ne $asset.Value.sha256){throw 'Call-flow audio hash mismatch'}
                if(-not ('OfficePromptWave' -as [type])){Add-Type -Path (Join-Path $PSScriptRoot 'Normalize-Prompt.cs')}
                $destination=Join-Path $Root ('sounds/'+$asset.Name+'-'+[guid]::NewGuid().ToString('N')+'.wav');$newFlowFiles+=$destination
                if($asset.Name -eq 'waiting'){Copy-Item -LiteralPath $source -Destination ($destination+'.before-level-v1.wav');$newFlowFiles+=$destination+'.before-level-v1.wav';[void][OfficePromptWave]::ConvertWaiting($source,$destination);[IO.File]::WriteAllText($destination+'.level-v1.sha256',(Get-FileHash -LiteralPath $destination).Hash,[Text.Encoding]::ASCII);$newFlowFiles+=$destination+'.level-v1.sha256'}else{[OfficePromptWave]::Convert($source,$destination)};$audio|Add-Member -NotePropertyName $asset.Name -NotePropertyValue ($destination.Replace('\','/'))
            }
            $flow.audio=$audio;$state|Add-Member -NotePropertyName call_flow -NotePropertyValue $flow -Force
        }
        $outgoing=if($Configuration.outgoing){[pscustomobject]@{enabled=$Configuration.outgoing.enabled;prefix=[string]$Configuration.outgoing.prefix}}else{[pscustomobject]@{enabled=$false;prefix='9'}}
        $state|Add-Member -NotePropertyName outgoing -NotePropertyValue $outgoing -Force
        $menu=[pscustomobject]@{enabled=$ivr.enabled;timeout_seconds=[int]$ivr.timeout_seconds;retries=[int]$ivr.retries;operator_number=$ivr.operator_number;choices=@($ivr.choices);prompt_path=$null;no_input_action=if($ivr.no_input_action){[string]$ivr.no_input_action}else{'legacy'};no_input_number=$ivr.no_input_number}
        if($scratch){$newPrompt=Join-Path $Root ('sounds/greeting-'+[guid]::NewGuid().ToString('N')+'.wav');Copy-Item -LiteralPath $scratch -Destination $newPrompt;$menu.prompt_path=$newPrompt}
        $state|Add-Member -NotePropertyName ivr -NotePropertyValue $menu -Force
        Write-LabConfiguration $Root $state
    }catch{
        if($backup){foreach($name in @('lab-state.json','accounts.html','conf/freeswitch.xml')){$old=Join-Path $backup ([IO.Path]::GetFileName($name));if(Test-Path -LiteralPath $old){Copy-Item -LiteralPath $old -Destination (Join-Path $Root $name) -Force}}}
        if($newPrompt -and (Test-Path -LiteralPath $newPrompt)){Remove-Item -LiteralPath $newPrompt -Force}
        foreach($path in $newFlowFiles){if(Test-Path -LiteralPath $path){Remove-Item -LiteralPath $path -Force}}
        throw
    }finally{if($scratch -and (Test-Path -LiteralPath $scratch)){Remove-Item -LiteralPath $scratch -Force}}
}
function Initialize-PbxWaitingAudioLevel([string]$Root){
    if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Stop the PBX before preparing waiting audio.'}
    $service=Get-Service -Name FreeSWITCH -ErrorAction SilentlyContinue
    if($service -and $service.Status -ne 'Stopped'){throw 'The Windows PBX service is active.'}
    $state=Read-PbxLabState $Root
    if(-not $state.call_flow -or -not $state.call_flow.audio -or -not $state.call_flow.audio.waiting){return}
    $sounds=[IO.Path]::GetFullPath((Join-Path $Root 'sounds')).TrimEnd('\')+'\'
    $path=[IO.Path]::GetFullPath([string]$state.call_flow.audio.waiting)
    # Only migrate a generated private asset; never overwrite an external source recording.
    if(-not $path.StartsWith($sounds,[StringComparison]::OrdinalIgnoreCase)){return}
    $item=Get-Item -LiteralPath $path
    $parent=$item
    while($parent){if(($parent.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected waiting audio path'};$parent=if($parent -is [IO.FileInfo]){$parent.Directory}else{$parent.Parent};if($parent -and $parent.FullName -eq [IO.Path]::GetPathRoot($path)){break}}
    if(-not ('OfficePromptWave' -as [type])){Add-Type -Path (Join-Path $PSScriptRoot 'Normalize-Prompt.cs')}
    $marker=$path+'.level-v1.sha256'
    if((Test-Path -LiteralPath $marker) -and [IO.File]::ReadAllText($marker).Trim() -eq (Get-FileHash -LiteralPath $path).Hash){return}
    $backup=$path+'.before-level-v1.wav'
    $original=if(Test-Path -LiteralPath $backup){$backup}else{$path}
    $temporary=$path+'.level-'+[guid]::NewGuid().ToString('N')+'.tmp'
    try{
        $gain=[OfficePromptWave]::ConvertWaiting($original,$temporary)
        if($gain -gt 1 -and (Get-FileHash -LiteralPath $temporary).Hash -ne (Get-FileHash -LiteralPath $path).Hash){

            if(Test-Path -LiteralPath $backup){[IO.File]::Replace($temporary,$path,$backup+'.replaced-'+[guid]::NewGuid().ToString('N'))}else{[IO.File]::Replace($temporary,$path,$backup)}
        }
        [IO.File]::WriteAllText($marker,(Get-FileHash -LiteralPath $path).Hash,[Text.Encoding]::ASCII)
    }finally{if(Test-Path -LiteralPath $temporary){Remove-Item -LiteralPath $temporary -Force}}
}
function Set-PbxModemGateway([string]$Root,[string]$Destination){
    if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Stop the PBX lab before preparing the modem gateway.'}
    $service=Get-Service -Name FreeSWITCH -ErrorAction SilentlyContinue
    if($service -and $service.Status -ne 'Stopped'){throw 'The Windows PBX service is active.'}
    $state=Read-PbxLabState $Root
    $allowed=@($state.accounts.extension);if($state.ivr -and $state.ivr.enabled){$allowed+='9197'};if($state.fax -and $state.fax.enabled){$allowed+=[string]$state.fax.number}
    if($Destination -notin $allowed){throw 'Select an existing extension or enabled IVR destination'}
    $secret=if($state.modem_gateway){$state.modem_gateway.password}else{New-LabSecret}
    $backup=Join-Path $Root ('gateway-backup-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($backup)
    foreach($name in @('lab-state.json','accounts.html','conf/freeswitch.xml')){Copy-Item -LiteralPath (Join-Path $Root $name) -Destination (Join-Path $backup ([IO.Path]::GetFileName($name)))}
    try {
        $state|Add-Member -NotePropertyName modem_gateway -NotePropertyValue ([pscustomobject]@{username='office_modem';password=$secret;destination=$Destination;greeting_protocol='vtx_initial_v3'}) -Force
        Write-LabConfiguration $Root $state
    }catch{foreach($name in @('lab-state.json','accounts.html','conf/freeswitch.xml')){Copy-Item -LiteralPath (Join-Path $backup ([IO.Path]::GetFileName($name))) -Destination (Join-Path $Root $name) -Force};throw}
}
Export-ModuleMember -Function Initialize-PbxWaitingAudioLevel,Initialize-PbxHistoryConfiguration,Assert-PbxOfficeConfiguration,New-PbxLabProfile,Read-PbxLabState,Invoke-PbxLabCommand,Get-PbxLabArguments,Get-PbxLabLocalAddress,Sync-PbxLabAddress,Import-PbxOfficeConfiguration,Set-PbxModemGateway
