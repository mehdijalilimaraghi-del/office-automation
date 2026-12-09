<?php

// Loopback-only synthetic IMAP peer. No real credentials or mailbox.
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $server) {
    exit(1);
}
echo stream_socket_get_name($server, false)."\n";
flush();
$socket = stream_socket_accept($server, 10);
if (! $socket) {
    exit(2);
}
stream_set_timeout($socket, 10);
$state = ['commands' => [], 'remaining' => [77, 88], 'deleted' => [88], 'copied' => []];
fwrite($socket, "* OK [CAPABILITY IMAP4rev1 UIDPLUS] fixture\r\n");
$header = "Date: Wed, 09 Dec 2026 10:00:00 +0330\r\nFrom: Sender <sender@example.test>\r\nTo: receiver@example.test\r\nSubject: Protocol fixture\r\nMessage-ID: <wire@example.test>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"unit-boundary\"\r\n\r\n";
$body = "--unit-boundary\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n<p>Hello IMAP</p><img src=\"https://tracker.test/pixel\">\r\n--unit-boundary\r\nContent-Type: text/plain; name=\"note.txt\"\r\nContent-Disposition: attachment; filename=\"note.txt\"\r\nContent-Transfer-Encoding: base64\r\n\r\ncHJpdmF0ZSBmaWxl\r\n--unit-boundary--\r\n";
while (($line = fgets($socket)) !== false) {
    [$tag,$command] = explode(' ', trim($line), 2);
    $state['commands'][] = $command;
    if (str_starts_with($command, 'CAPABILITY')) {
        fwrite($socket, "* CAPABILITY IMAP4rev1 UIDPLUS\r\n$tag OK capability\r\n");
    } elseif ($command === 'NOOP') {
        fwrite($socket, "$tag OK noop\r\n");
    } elseif (str_starts_with($command, 'LOGIN')) {
        fwrite($socket, "$tag OK login\r\n");
    } elseif (str_starts_with($command, 'SELECT')) {
        fwrite($socket, "* FLAGS (\\Seen \\Deleted)\r\n* 2 EXISTS\r\n* OK [UIDVALIDITY 321] stable\r\n* OK [UIDNEXT 90] next\r\n$tag OK [READ-WRITE] select\r\n");
    } elseif (str_starts_with($command, 'LIST ')) {
        fwrite($socket, "* LIST (\\HasNoChildren) \"/\" \"INBOX\"\r\n* LIST (\\HasNoChildren) \"/\" \"Sent\"\r\n* LIST (\\HasNoChildren) \"/\" \"Trash\"\r\n$tag OK listed\r\n");
    } elseif (str_starts_with($command, 'UID SEARCH ')) {
        fwrite($socket, "* SEARCH 77\r\n$tag OK searched\r\n");
    } elseif (str_starts_with($command, 'STATUS ')) {
        fwrite($socket, "* STATUS \"INBOX\" (MESSAGES 1 UNSEEN 1 UIDNEXT 90 UIDVALIDITY 321)\r\n$tag OK status\r\n");
    } elseif (str_starts_with($command, 'UID FETCH ') && str_contains($command, 'BODY.PEEK[TEXT]')) {
        fwrite($socket, '* 1 FETCH (UID 77 BODY[TEXT] {'.strlen($body)."}\r\n".$body.")\r\n$tag OK body\r\n");
    } elseif (str_starts_with($command, 'UID FETCH ') && str_contains($command, 'RFC822.HEADER')) {
        fwrite($socket, '* 1 FETCH (UID 77 RFC822.HEADER {'.strlen($header)."}\r\n".$header.")\r\n$tag OK header\r\n");
    } elseif (str_starts_with($command, 'UID FETCH ') && str_contains($command, 'RFC822.SIZE')) {
        fwrite($socket, '* 1 FETCH (UID 77 RFC822.SIZE '.(strlen($header) + strlen($body)).")\r\n$tag OK size\r\n");
    } elseif (str_starts_with($command, 'UID FETCH ') && str_contains($command, 'FLAGS')) {
        fwrite($socket, "* 1 FETCH (UID 77 FLAGS ())\r\n$tag OK flags\r\n");
    } elseif (str_starts_with($command, 'FETCH ') && str_contains($command, 'UID')) {
        fwrite($socket, "* 1 FETCH (UID 77)\r\n* 2 FETCH (UID 88)\r\n$tag OK ids\r\n");
    } elseif (str_starts_with($command, 'UID COPY 77 ')) {
        $state['copied'][] = 77;
        fwrite($socket, "$tag OK copied\r\n");
    } elseif (str_starts_with($command, 'UID STORE 77 ')) {
        $state['deleted'][] = 77;
        fwrite($socket, "$tag OK stored\r\n");
    } elseif ($command === 'UID EXPUNGE 77') {
        $state['remaining'] = [88];
        fwrite($socket, "* 1 EXPUNGE\r\n$tag OK removed\r\n");
    } elseif ($command === 'LOGOUT') {
        fwrite($socket, "* BYE goodbye\r\n$tag OK logout\r\n");
        break;
    } else {
        fwrite($socket, "$tag BAD unexpected\r\n");
    }
}
file_put_contents($argv[1], json_encode($state));
fclose($socket);
fclose($server);
