#requires -Version 5.1
Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing
$script:LocalUi=$null

function Show-TelephonyExtensionEditor {
 param([int]$RowIndex=-1)
 $ui=$script:LocalUi
 $row=if($RowIndex -ge 0){$ui.grid.Rows[$RowIndex]}else{$null}
 $window=[Windows.Forms.Form]::new();$window.Text=if($row){'ویرایش داخلی'}else{'افزودن داخلی'};$window.Size=[Drawing.Size]::new(530,410);$window.FormBorderStyle='FixedDialog';$window.MaximizeBox=$false;$window.MinimizeBox=$false;$window.StartPosition='CenterParent';$window.RightToLeft='Yes';$window.RightToLeftLayout=$true;$window.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$window.BackColor=[Drawing.Color]::White
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(24);$layout.ColumnCount=2;$layout.RowCount=5
 [void]$layout.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Absolute,140));[void]$layout.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Percent,100))
 foreach($height in @(55,55,45,70,55)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $numberLabel=[Windows.Forms.Label]::new();$numberLabel.Text='شماره داخلی';$numberLabel.Dock='Fill'
 $number=[Windows.Forms.TextBox]::new();$number.Dock='Fill';$number.RightToLeft='No';$number.MaxLength=6;$number.Name='extensionNumber'
 $nameLabel=[Windows.Forms.Label]::new();$nameLabel.Text='نام شخص یا واحد';$nameLabel.Dock='Fill'
 $name=[Windows.Forms.TextBox]::new();$name.Dock='Fill';$name.MaxLength=100;$name.Name='extensionLabel'
 if($row){$number.Text=[string]$row.Cells[0].Value;$name.Text=[string]$row.Cells[1].Value}
 $outbound=[Windows.Forms.CheckBox]::new();$outbound.Text='اجازه تماس بیرونی برای این داخلی';$outbound.Dock='Fill';$outbound.Name='allowOutbound'
 if($row){$outbound.Checked=($row.Cells[2].Value -eq $true)}
 $errorLabel=[Windows.Forms.Label]::new();$errorLabel.Dock='Fill';$errorLabel.ForeColor=[Drawing.Color]::FromArgb(185,28,28)
 $buttons=[Windows.Forms.FlowLayoutPanel]::new();$buttons.Dock='Fill'
 $confirm=[Windows.Forms.Button]::new();$confirm.Text='تأیید داخلی';$confirm.Name='confirmExtension';$confirm.Size=[Drawing.Size]::new(150,42);$confirm.BackColor=[Drawing.Color]::FromArgb(67,56,202);$confirm.ForeColor=[Drawing.Color]::White;$confirm.FlatStyle='Flat'
 $cancel=[Windows.Forms.Button]::new();$cancel.Text='انصراف';$cancel.Size=[Drawing.Size]::new(100,42);$cancel.DialogResult='Cancel'
 [void]$buttons.Controls.Add($confirm);[void]$buttons.Controls.Add($cancel)
 [void]$layout.Controls.Add($numberLabel,0,0);[void]$layout.Controls.Add($number,1,0);[void]$layout.Controls.Add($nameLabel,0,1);[void]$layout.Controls.Add($name,1,1);[void]$layout.Controls.Add($outbound,0,2);$layout.SetColumnSpan($outbound,2);[void]$layout.Controls.Add($errorLabel,0,3);$layout.SetColumnSpan($errorLabel,2);[void]$layout.Controls.Add($buttons,0,4);$layout.SetColumnSpan($buttons,2)
 [void]$window.Controls.Add($layout);$window.AcceptButton=$confirm;$window.CancelButton=$cancel
 $script:ExtensionEditor=@{window=$window;number=$number;name=$name;outbound=$outbound;error=$errorLabel;row=$row;index=$RowIndex}
 $confirm.Add_Click({
  $edit=$script:ExtensionEditor;$ui=$script:LocalUi;$value=$edit.number.Text.Trim()
  if($value -notmatch '\A[1-9][0-9]{2,5}\z' -or $value -in @('9196','9197')){$edit.error.Text='شماره باید ۳ تا ۶ رقم باشد؛ ۹۱۹۶ و ۹۱۹۷ رزرو هستند.';return}
  foreach($candidate in $ui.grid.Rows){if($candidate.Index -ne $edit.index -and [string]$candidate.Cells[0].Value -eq $value){$edit.error.Text='این شماره داخلی قبلاً تعریف شده است.';return}}
  if(-not $edit.name.Text.Trim()){$edit.error.Text='نام شخص یا واحد را وارد کنید.';return}
  if($edit.row){
   $old=[string]$edit.row.Cells[0].Value;$edit.row.Cells[0].Value=$value;$edit.row.Cells[1].Value=$edit.name.Text.Trim();$edit.row.Cells[2].Value=$edit.outbound.Checked
   if($ui.target.Text.Trim() -eq $old){$ui.target.Text=$value}
   if($ui.noInputTarget -and [string]$ui.noInputTarget.SelectedItem -eq $old){$ui.noInputTarget.Items.Remove($old);[void]$ui.noInputTarget.Items.Add($value);$ui.noInputTarget.SelectedItem=$value}
   foreach($choice in $ui.choices.Rows){if(-not $choice.IsNewRow -and [string]$choice.Cells[1].Value -eq $old){$choice.Cells[1].Value=$value}}
  }else{[void]$ui.grid.Rows.Add($value,$edit.name.Text.Trim(),$edit.outbound.Checked)}
  $ui.message.Text='تغییر داخلی آماده است؛ برای ثبت در مرکز تلفن «ذخیره و اعمال» را بزنید.'
  $edit.window.DialogResult='OK';$edit.window.Close()
 })
 try{[void]$window.ShowDialog($ui.form)}finally{$window.Dispose();$script:ExtensionEditor=$null}
}

function Show-TelephonyLocalSettings {
 param([Windows.Forms.Form]$Owner,[string]$LabRoot,[string]$EngineDirectory,[string]$DataRoot)
 $state=Read-PbxLabState $LabRoot
 $form=[Windows.Forms.Form]::new();$form.Text='تنظیمات مستقل تلفن سازمانی';$form.Size=[Drawing.Size]::new(850,760);$form.MinimumSize=[Drawing.Size]::new(700,600);$form.StartPosition='CenterParent';$form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.BackColor=[Drawing.Color]::FromArgb(248,250,252)
 $area=[Windows.Forms.Screen]::FromControl($Owner).WorkingArea
 $form.AutoScaleMode='Dpi';$form.Size=[Drawing.Size]::new([Math]::Min(850,[int]($area.Width*0.94)),[Math]::Min(760,[int]($area.Height*0.94)))
 $form.MinimumSize=[Drawing.Size]::new([Math]::Min(700,$form.Width),[Math]::Min(560,$form.Height))
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(24);$layout.ColumnCount=1;$layout.RowCount=7
 foreach($height in @(60,210,55,55,70,75,60)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $layout.AutoScroll=$true
 $title=[Windows.Forms.Label]::new();$title.Text='داخلی‌ها و مسیر تماس را روی همین کامپیوتر مدیریت کنید.';$title.Dock='Fill';$title.ForeColor=[Drawing.Color]::FromArgb(49,46,129)
 $grid=[Windows.Forms.DataGridView]::new();$grid.Dock='Fill';$grid.BackgroundColor=[Drawing.Color]::White;$grid.AutoSizeColumnsMode='Fill';$grid.RowHeadersVisible=$true;$grid.AllowUserToAddRows=$false;$grid.ReadOnly=$true;$grid.SelectionMode='FullRowSelect';$grid.MultiSelect=$false;$grid.AllowUserToDeleteRows=$true
 $grid.BorderStyle='None';$grid.CellBorderStyle='SingleHorizontal';$grid.GridColor=[Drawing.Color]::FromArgb(226,232,240);$grid.RowHeadersVisible=$false;$grid.RowTemplate.Height=40;$grid.EnableHeadersVisualStyles=$false
 $grid.ColumnHeadersDefaultCellStyle.BackColor=[Drawing.Color]::FromArgb(241,245,249);$grid.ColumnHeadersDefaultCellStyle.ForeColor=[Drawing.Color]::FromArgb(51,65,85);$grid.ColumnHeadersHeight=44
 $grid.DefaultCellStyle.SelectionBackColor=[Drawing.Color]::FromArgb(224,231,255);$grid.DefaultCellStyle.SelectionForeColor=[Drawing.Color]::FromArgb(49,46,129);$grid.DefaultCellStyle.Padding=[Windows.Forms.Padding]::new(8)
 [void]$grid.Columns.Add('number','شماره داخلی');[void]$grid.Columns.Add('label','نام شخص یا واحد')
 $permissionColumn=[Windows.Forms.DataGridViewCheckBoxColumn]::new();$permissionColumn.Name='allowOutbound';$permissionColumn.HeaderText='تماس بیرونی';[void]$grid.Columns.Add($permissionColumn)
 foreach($account in $state.accounts){[void]$grid.Rows.Add([string]$account.extension,[string]$account.label,($account.allow_outbound -eq $true))}
 $routePanel=[Windows.Forms.FlowLayoutPanel]::new();$routePanel.Dock='Fill'
 $routeLabel=[Windows.Forms.Label]::new();$routeLabel.Text='مسیر ورودی / اپراتور';$routeLabel.AutoSize=$true
 $mode=[Windows.Forms.ComboBox]::new();$mode.DropDownStyle='DropDownList';$mode.Width=210;[void]$mode.Items.Add('اتصال مستقیم به داخلی');[void]$mode.Items.Add('پخش راهنما و انتخاب داخلی');$mode.SelectedIndex=if($state.modem_gateway.destination -eq '9197'){1}else{0}
 $target=[Windows.Forms.TextBox]::new();$target.Width=110;$target.RightToLeft='No';$target.Text=if($mode.SelectedIndex -eq 1){$state.ivr.operator_number}else{$state.modem_gateway.destination}
 foreach($item in @($routeLabel,$mode,$target)){[void]$routePanel.Controls.Add($item)}
 $audioPanel=[Windows.Forms.FlowLayoutPanel]::new();$audioPanel.Dock='Fill'
 $audio=[Windows.Forms.TextBox]::new();$audio.ReadOnly=$true;$audio.Width=480;$audio.RightToLeft='No';$audio.Text=if($state.ivr){$state.ivr.prompt_path}else{''}
 $browse=[Windows.Forms.Button]::new();$browse.Text='انتخاب پیام WAV';$browse.Size=[Drawing.Size]::new(170,38)
 $browse.Add_Click({$dialog=[Windows.Forms.OpenFileDialog]::new();$dialog.Filter='WAV audio (*.wav)|*.wav';try{if($dialog.ShowDialog() -eq 'OK'){$script:LocalUi.audio.Text=$dialog.FileName}}finally{$dialog.Dispose()}})
 [void]$audioPanel.Controls.Add($audio);[void]$audioPanel.Controls.Add($browse)
 $choices=[Windows.Forms.DataGridView]::new();$choices.Dock='Fill';$choices.AutoSizeColumnsMode='Fill';$choices.BackgroundColor=[Drawing.Color]::White;$choices.RowHeadersVisible=$false;$choices.AllowUserToAddRows=$true;$choices.AllowUserToDeleteRows=$true;$choices.BorderStyle='None';$choices.RowTemplate.Height=38
 $choices.ColumnHeadersHeightSizeMode='DisableResizing';$choices.ColumnHeadersHeight=46;$choices.EnableHeadersVisualStyles=$false
 $choices.ColumnHeadersDefaultCellStyle.BackColor=[Drawing.Color]::FromArgb(241,245,249);$choices.ColumnHeadersDefaultCellStyle.Alignment='MiddleRight';$choices.DefaultCellStyle.Padding=[Windows.Forms.Padding]::new(6)
 $choices.CellBorderStyle='SingleHorizontal';$choices.GridColor=[Drawing.Color]::FromArgb(226,232,240);$choices.DefaultCellStyle.SelectionBackColor=[Drawing.Color]::FromArgb(224,231,255);$choices.DefaultCellStyle.SelectionForeColor=[Drawing.Color]::FromArgb(49,46,129)
 $digitColumn=[Windows.Forms.DataGridViewComboBoxColumn]::new();$digitColumn.Name='digit';$digitColumn.HeaderText='کلید تماس‌گیرنده';foreach($digit in 0..9){[void]$digitColumn.Items.Add([string]$digit)}
 [void]$choices.Columns.Add($digitColumn);[void]$choices.Columns.Add('number','داخلی مقصد')
 if($state.ivr){foreach($choice in $state.ivr.choices){[void]$choices.Rows.Add([string]$choice.digit,[string]$choice.number)}}
 $message=[Windows.Forms.Label]::new();$message.Dock='Fill';$message.Text='در «مسیر تماس»، مقصد مستقیم یا اپراتور و کلیدها را تعیین کنید. در تب «در صورت سکوت»، تکرار پیام یا اتصال خودکار به داخلی را انتخاب کنید. شماره کامل داخلی نیز قابل شماره‌گیری است.'
 $buttons=[Windows.Forms.FlowLayoutPanel]::new();$buttons.Dock='Fill'
 $save=[Windows.Forms.Button]::new();$save.Text='ذخیره و اعمال';$save.Size=[Drawing.Size]::new(170,42);$save.BackColor=[Drawing.Color]::FromArgb(67,56,202);$save.ForeColor=[Drawing.Color]::White;$save.FlatStyle='Flat'
 $cancel=[Windows.Forms.Button]::new();$cancel.Text='بستن';$cancel.Size=[Drawing.Size]::new(100,42);$cancel.Add_Click({$script:LocalUi.form.Close()})
 [void]$buttons.Controls.Add($save);[void]$buttons.Controls.Add($cancel)
 $layout.RowStyles.Clear();$layout.RowCount=3
 [void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100))
 [void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,100))
 [void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,65))
 $tabs=[Windows.Forms.TabControl]::new();$tabs.Dock='Fill';$tabs.RightToLeft='Yes';$tabs.RightToLeftLayout=$true;$tabs.Padding=[Drawing.Point]::new(20,12)
 $extensionTab=[Windows.Forms.TabPage]::new('داخلی‌ها');$routeTab=[Windows.Forms.TabPage]::new('مسیر تماس');$audioTab=[Windows.Forms.TabPage]::new('پیام راهنما')
 foreach($tab in @($extensionTab,$routeTab,$audioTab)){$tab.Padding=[Windows.Forms.Padding]::new(18);$tab.BackColor=[Drawing.Color]::White;[void]$tabs.TabPages.Add($tab)}
 $extensionLayout=[Windows.Forms.TableLayoutPanel]::new();$extensionLayout.Dock='Fill';$extensionLayout.RowCount=2
 [void]$extensionLayout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,70));[void]$extensionLayout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100))
 $extensionToolbar=[Windows.Forms.FlowLayoutPanel]::new();$extensionToolbar.Dock='Fill'
 $addExtension=[Windows.Forms.Button]::new();$addExtension.Text='افزودن داخلی';$addExtension.Name='addExtension';$addExtension.Size=[Drawing.Size]::new(165,44)
 $editExtension=[Windows.Forms.Button]::new();$editExtension.Text='ویرایش داخلی';$editExtension.Name='editExtension';$editExtension.Size=[Drawing.Size]::new(165,44)
 [void]$extensionToolbar.Controls.Add($addExtension);[void]$extensionToolbar.Controls.Add($editExtension)
 $addExtension.Add_Click({Show-TelephonyExtensionEditor})
 $editExtension.Add_Click({$ui=$script:LocalUi;if($ui.grid.CurrentRow){Show-TelephonyExtensionEditor -RowIndex $ui.grid.CurrentRow.Index}else{$ui.message.Text='ابتدا داخلی موردنظر را از فهرست انتخاب کنید.'}})
 $grid.Add_CellDoubleClick({param($sender,$event)if($event.RowIndex -ge 0){Show-TelephonyExtensionEditor -RowIndex $event.RowIndex}})
 [void]$extensionLayout.Controls.Add($extensionToolbar);[void]$extensionLayout.Controls.Add($grid);[void]$extensionTab.Controls.Add($extensionLayout)
 $routeLayout=[Windows.Forms.TableLayoutPanel]::new();$routeLayout.Dock='Fill';$routeLayout.RowCount=3
 foreach($height in @(70,55)){[void]$routeLayout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 [void]$routeLayout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100))
 $silencePanel=[Windows.Forms.TableLayoutPanel]::new();$silencePanel.Dock='Fill';$silencePanel.RowCount=3;$silencePanel.ColumnCount=2
 [void]$silencePanel.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Absolute,200));[void]$silencePanel.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Percent,100))
 foreach($height in @(55,50,50)){[void]$silencePanel.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $silenceLabel=[Windows.Forms.Label]::new();$silenceLabel.Text='اگر کلیدی زده نشد';$silenceLabel.Dock='Fill'
 $noInput=[Windows.Forms.ComboBox]::new();$noInput.Name='noInputAction';$noInput.Dock='Top';$noInput.DropDownStyle='DropDownList';[void]$noInput.Items.Add('تکرار پیام تا ورود شماره');[void]$noInput.Items.Add('اتصال به داخلی پس از یک نوبت انتظار');$noInput.SelectedIndex=if($state.ivr.no_input_action -eq 'repeat'){0}else{1}
 $noInputLabel=[Windows.Forms.Label]::new();$noInputLabel.Text='داخلی مقصد در صورت سکوت';$noInputLabel.Dock='Fill'
 $noInputTarget=[Windows.Forms.ComboBox]::new();$noInputTarget.Name='noInputNumber';$noInputTarget.Dock='Top';$noInputTarget.DropDownStyle='DropDownList';$noInputTarget.RightToLeft='No'
 foreach($account in $state.accounts){[void]$noInputTarget.Items.Add([string]$account.extension)}
 $noInputTarget.SelectedItem=if($state.ivr.no_input_number){[string]$state.ivr.no_input_number}elseif($state.ivr.operator_number){[string]$state.ivr.operator_number}else{[string]$state.accounts[0].extension}
 $noInputTarget.Enabled=$noInput.SelectedIndex -eq 1
 $noInput.Add_SelectedIndexChanged({$ui=$script:LocalUi;if($ui){$ui.noInputTarget.Enabled=$ui.noInput.SelectedIndex -eq 1}})
 $noInputTarget.Add_DropDown({$ui=$script:LocalUi;$selected=[string]$ui.noInputTarget.SelectedItem;$ui.noInputTarget.Items.Clear();foreach($row in $ui.grid.Rows){if(-not $row.IsNewRow){[void]$ui.noInputTarget.Items.Add([string]$row.Cells[0].Value)}};$ui.noInputTarget.SelectedItem=$selected})
 $waitLabel=[Windows.Forms.Label]::new();$waitLabel.Text='فرصت ورود شماره (ثانیه)';$waitLabel.Dock='Fill'
 $wait=[Windows.Forms.NumericUpDown]::new();$wait.Name='inputTimeout';$wait.Minimum=3;$wait.Maximum=30;$wait.Value=if($state.ivr){[int]$state.ivr.timeout_seconds}else{10};$wait.Dock='Top'
 foreach($pair in @(@($silenceLabel,$noInput),@($noInputLabel,$noInputTarget),@($waitLabel,$wait))){[void]$silencePanel.Controls.Add($pair[0]);[void]$silencePanel.Controls.Add($pair[1])}
 $silenceHint=[Windows.Forms.Label]::new();$silenceHint.Dock='Fill';$silenceHint.Text='در حالت تکرار، سکوت باعث انتقال نمی‌شود. در حالت اتصال، پیام یک بار پخش می‌شود. اپراتورِ بالای صفحه مقصد شماره‌های نامعتبر است.'
 $hint=[Windows.Forms.Label]::new();$hint.Dock='Fill';$hint.Text='کلید تماس‌گیرنده و داخلی مقصد را انتخاب کنید. برای حذف، ردیف را انتخاب و کلید Delete را بزنید.'
 foreach($item in @($routePanel,$hint,$choices)){[void]$routeLayout.Controls.Add($item)};[void]$routeTab.Controls.Add($routeLayout)
 $silenceTab=[Windows.Forms.TabPage]::new('در صورت سکوت');$silenceTab.Name='silencePolicy';$silenceTab.Padding=[Windows.Forms.Padding]::new(18);$silenceTab.BackColor=[Drawing.Color]::White;[void]$tabs.TabPages.Add($silenceTab)
 $silenceLayout=[Windows.Forms.TableLayoutPanel]::new();$silenceLayout.Dock='Fill';$silenceLayout.AutoScroll=$true;$silenceLayout.RowCount=3
 foreach($height in @(70,165,110)){[void]$silenceLayout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $silenceTitle=[Windows.Forms.Label]::new();$silenceTitle.Dock='Fill';$silenceTitle.Text='پس از پخش پیام، اگر تماس‌گیرنده هیچ شماره‌ای وارد نکرد، چه اتفاقی بیفتد؟';$silenceTitle.ForeColor=[Drawing.Color]::FromArgb(49,46,129)
 foreach($item in @($silenceTitle,$silencePanel,$silenceHint)){[void]$silenceLayout.Controls.Add($item)};[void]$silenceTab.Controls.Add($silenceLayout)
 $audioLayout=[Windows.Forms.FlowLayoutPanel]::new();$audioLayout.Dock='Fill';$audioLayout.FlowDirection='TopDown';$audioLayout.WrapContents=$false
 $audioHint=[Windows.Forms.Label]::new();$audioHint.Text='فایل خوشامدگویی را انتخاب کنید. قبل از ذخیره می‌توانید آن را بشنوید.';$audioHint.Size=[Drawing.Size]::new(680,65)
 $audioPanel.Size=[Drawing.Size]::new(680,100);$audioPanel.Dock='None'
 $preview=[Windows.Forms.Button]::new();$preview.Text='شنیدن پیام انتخاب‌شده';$preview.Size=[Drawing.Size]::new(230,44)
 $preview.Add_Click({try{$ui=$script:LocalUi;if($ui.player){$ui.player.Stop();$ui.player.Dispose()};$ui.player=[Media.SoundPlayer]::new($ui.audio.Text);$ui.player.Play()}catch{$script:LocalUi.message.Text='پخش فایل ممکن نشد؛ یک فایل WAV معتبر انتخاب کنید.'}})
 foreach($item in @($audioHint,$audioPanel,$preview)){[void]$audioLayout.Controls.Add($item)};[void]$audioTab.Controls.Add($audioLayout)
 $outboundTab=[Windows.Forms.TabPage]::new('تماس خروجی');$outboundTab.Padding=[Windows.Forms.Padding]::new(18);$outboundTab.BackColor=[Drawing.Color]::White;[void]$tabs.TabPages.Add($outboundTab)
 $outLayout=[Windows.Forms.TableLayoutPanel]::new();$outLayout.Dock='Fill';$outLayout.ColumnCount=1;$outLayout.RowCount=4
 foreach($height in @(55,40,55,130)){[void]$outLayout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $outEnabled=[Windows.Forms.CheckBox]::new();$outEnabled.Text='فعال‌سازی تماس از داخلی‌ها به خط بیرونی';$outEnabled.Dock='Fill';$outEnabled.Checked=($state.outgoing -and $state.outgoing.enabled)
 $prefixLabel=[Windows.Forms.Label]::new();$prefixLabel.Dock='Fill';$prefixLabel.Text='پیش‌شماره دسترسی به خط بیرونی'
 $prefix=[Windows.Forms.TextBox]::new();$prefix.Dock='Top';$prefix.RightToLeft='No';$prefix.MaxLength=3;$prefix.Text=if($state.outgoing){$state.outgoing.prefix}else{'9'}
 $outHelp=[Windows.Forms.Label]::new();$outHelp.Dock='Fill';$outHelp.Text='مثلاً با پیش‌شماره 9، ابتدا 9 و سپس شماره مقصد را در نرم‌افزار تلفن وارد کنید. اجازه تماس بیرونی را برای هر داخلی از «ویرایش داخلی» مشخص کنید. یک خط هم‌زمان فقط یک تماس بیرونی دارد.'
 foreach($item in @($outEnabled,$prefixLabel,$prefix,$outHelp)){[void]$outLayout.Controls.Add($item)};[void]$outboundTab.Controls.Add($outLayout)
 foreach($item in @($tabs,$message,$buttons)){[void]$layout.Controls.Add($item)}
 [void]$form.Controls.Add($layout)
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=200
 $script:LocalUi=@{form=$form;grid=$grid;mode=$mode;target=$target;audio=$audio;choices=$choices;message=$message;save=$save;cancel=$cancel;timer=$timer;operation=$null;lab=$LabRoot;engine=$EngineDirectory;data=$DataRoot;success=$false;player=$null;outgoingEnabled=$outEnabled;outgoingPrefix=$prefix;addExtension=$addExtension;editExtension=$editExtension}
 $script:LocalUi.noInput=$noInput;$script:LocalUi.noInputTarget=$noInputTarget;$script:LocalUi.inputTimeout=$wait
 $script:LocalUi.invalidRetries=if($state.ivr){[int]$state.ivr.retries}else{2}
 $save.Add_Click({
  $ui=$script:LocalUi
  try{
   [void]$ui.grid.EndEdit();$extensions=@()
   foreach($row in $ui.grid.Rows){if($row.IsNewRow){continue};$extensions+=[pscustomobject]@{number=([string]$row.Cells[0].Value).Trim();label=([string]$row.Cells[1].Value).Trim();allow_outbound=($row.Cells[2].Value -eq $true)}}
   [void]$ui.choices.EndEdit();$choices=@()
   foreach($row in $ui.choices.Rows){if($row.IsNewRow){continue};$choices+=[pscustomobject]@{digit=([string]$row.Cells[0].Value).Trim();number=([string]$row.Cells[1].Value).Trim()}}
   if(-not $extensions.Count -or @($extensions.number|Select-Object -Unique).Count -ne $extensions.Count){throw 'حداقل یک داخلی با شماره غیرتکراری تعریف کنید.'}
   foreach($extension in $extensions){if($extension.number -notmatch '\A[1-9][0-9]{2,5}\z' -or $extension.number -in @('9196','9197')){throw 'شماره داخلی باید ۳ تا ۶ رقم باشد؛ ۹۱۹۶ و ۹۱۹۷ رزرو هستند.'}}
   foreach($choice in $choices){if($choice.digit -notmatch '\A[0-9]\z' -or $choice.number -notin $extensions.number){throw 'برای هر کلید، یک داخلی موجود انتخاب کنید.'}}
   if(@($choices.digit|Select-Object -Unique).Count -ne $choices.Count){throw 'کلیدهای راهنما نباید تکراری باشند.'}
   if($ui.target.Text.Trim() -notin $extensions.number){throw 'مقصد تماس یا اپراتور باید یکی از داخلی‌های موجود باشد.'}
   if($ui.outgoingPrefix.Text.Trim() -notmatch '\A[0-9]{1,3}\z'){throw 'پیش‌شماره خط بیرونی باید یک تا سه رقم انگلیسی باشد.'}
   if($ui.outgoingEnabled.Checked -and @($extensions|Where-Object {$_.allow_outbound}).Count -eq 0){throw 'ابتدا اجازه تماس بیرونی را برای حداقل یک داخلی فعال کنید.'}
   $enabled=$ui.mode.SelectedIndex -eq 1
   if($enabled -and $ui.noInput.SelectedIndex -eq 1 -and [string]$ui.noInputTarget.SelectedItem -notin $extensions.number){throw 'برای سکوت تماس‌گیرنده یک داخلی مقصد انتخاب کنید.'}
   if($enabled -and -not (Test-Path -LiteralPath $ui.audio.Text)){throw 'برای راهنمای صوتی فایل WAV انتخاب کنید.'}
   $configuration=[pscustomobject]@{schema_version=1;type='office_telephony_configuration';extensions=$extensions;outgoing=[pscustomobject]@{enabled=$ui.outgoingEnabled.Checked;prefix=$ui.outgoingPrefix.Text.Trim()};ivr=[pscustomobject]@{enabled=$enabled;timeout_seconds=10;retries=2;operator_number=if($enabled){$ui.target.Text.Trim()}else{$null};choices=$choices;audio_file=if($enabled){'greeting.wav'}else{$null}};incoming=[pscustomobject]@{mode=if($enabled){'ivr'}else{'extension'};number=$ui.target.Text.Trim()}}
   $configuration.ivr.timeout_seconds=[int]$ui.inputTimeout.Value
   $configuration.ivr.retries=$ui.invalidRetries
   $configuration.ivr|Add-Member -NotePropertyName no_input_action -NotePropertyValue $(if($ui.noInput.SelectedIndex -eq 0){'repeat'}else{'transfer'})
   $configuration.ivr|Add-Member -NotePropertyName no_input_number -NotePropertyValue $(if($ui.noInput.SelectedIndex -eq 1){[string]$ui.noInputTarget.SelectedItem}else{$null})
   Assert-PbxOfficeConfiguration $configuration
   $directory=Join-Path $ui.lab ('local-settings-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($directory)
   if($enabled){Copy-Item -LiteralPath $ui.audio.Text -Destination (Join-Path $directory 'greeting.wav')}
   $path=Join-Path $directory 'office-telephony.json';[IO.File]::WriteAllText($path,($configuration|ConvertTo-Json -Depth 12),[Text.UTF8Encoding]::new($false))
   $ui.save.Enabled=$false;$ui.grid.Enabled=$false;$ui.message.Text='در حال بررسی و اعمال تنظیمات…'
   $ui.operation=Start-TelephonyDesktopOperation 'LocalApply' @{LocalConfigurationPath=$path;DataRoot=$ui.data;LabRoot=$ui.lab;EngineDirectory=$ui.engine};$ui.timer.Start()
  }catch{$ui.message.Text='ذخیره نشد: '+$_.Exception.Message;$ui.save.Enabled=$true;$ui.grid.Enabled=$true}
 })
 $timer.Add_Tick({
  $ui=$script:LocalUi;if(-not $ui.operation -or -not $ui.operation.handle.IsCompleted){return}
  $result=Receive-TelephonyDesktopOperation $ui.operation;$ui.operation=$null;$ui.timer.Stop();$ui.save.Enabled=$true;$ui.grid.Enabled=$true
  if($result.success){$ui.success=$true;$ui.message.Text='تنظیمات مستقل ذخیره و روی مرکز تلفن اعمال شد.'}
  else{$ui.message.Text=Get-TelephonyDesktopMessage $result.error_code}
 })
 $form.Add_FormClosing({param($sender,$event)if($script:LocalUi.operation){$event.Cancel=$true;$script:LocalUi.message.Text='در حال پایان عملیات؛ لطفاً صبر کنید.'}})
 try{[void]$form.ShowDialog($Owner);return $script:LocalUi.success}
 finally{if($script:LocalUi.player){$script:LocalUi.player.Stop();$script:LocalUi.player.Dispose()};$timer.Stop();$timer.Dispose();$form.Dispose();$script:LocalUi=$null}
}

function Show-TelephonyLocalAccounts {
 param([Windows.Forms.Form]$Owner,[string]$LabRoot)
 $state=Read-PbxLabState $LabRoot
 $window=[Windows.Forms.Form]::new();$window.Text='مشخصات اتصال داخلی‌ها';$window.Size=[Drawing.Size]::new(880,580);$window.MinimumSize=[Drawing.Size]::new(720,480);$window.StartPosition='CenterParent';$window.RightToLeft='Yes';$window.RightToLeftLayout=$true;$window.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular)
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(24);$layout.RowCount=3;$layout.ColumnCount=1
 [void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,105));[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100));[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,85))
 $server=[Windows.Forms.TextBox]::new();$server.Dock='Fill';$server.ReadOnly=$true;$server.Multiline=$true;$server.RightToLeft='No';$server.Text='SIP Server / Proxy: '+$state.bind_address+':'+$state.sip_port+[Environment]::NewLine+'Domain: '+$state.bind_address+[Environment]::NewLine+'Transport: UDP'
 $grid=[Windows.Forms.DataGridView]::new();$grid.Dock='Fill';$grid.ReadOnly=$true;$grid.AllowUserToAddRows=$false;$grid.AllowUserToDeleteRows=$false;$grid.RowHeadersVisible=$false;$grid.AutoSizeColumnsMode='Fill';$grid.BackgroundColor=[Drawing.Color]::White;$grid.BorderStyle='None';$grid.RowTemplate.Height=40
 [void]$grid.Columns.Add('extension','داخلی / نام کاربری');[void]$grid.Columns.Add('password','رمز داخلی')
 $grid.Columns[1].FillWeight=250
 foreach($account in $state.accounts){[void]$grid.Rows.Add([string]$account.extension,[string]$account.password)}
 $notice=[Windows.Forms.Label]::new();$notice.Dock='Fill';$notice.Padding=[Windows.Forms.Padding]::new(0,15,0,0);$notice.Text='این اطلاعات خصوصی‌اند. در MicroSIP یا برنامه SIP گوشی، شماره داخلی را در نام کاربری و شناسه ورود وارد کنید. رمزها را در گزارش یا تصویر ارسالی منتشر نکنید.'
 foreach($item in @($server,$grid,$notice)){[void]$layout.Controls.Add($item)};[void]$window.Controls.Add($layout)
 try{[void]$window.ShowDialog($Owner)}finally{$window.Dispose()}
}

Export-ModuleMember -Function Show-TelephonyLocalSettings,Show-TelephonyLocalAccounts
