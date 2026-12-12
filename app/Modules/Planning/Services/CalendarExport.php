<?php

namespace App\Modules\Planning\Services;

final class CalendarExport
{
    private function text(string $v): string
    {
        return str_replace(['\\', "\r\n", "\r", "\n", ';', ','], ['\\\\', '\\n', '\\n', '\\n', '\\;', '\\,'], $v);
    }

    public function render(iterable $meetings): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Office Automation//Private Calendar//FA', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        foreach ($meetings as $m) {
            $lines = array_merge($lines, ['BEGIN:VEVENT', 'UID:meeting-'.$m->id.'@office-automation.local', 'SEQUENCE:'.$m->revision, 'DTSTAMP:'.$m->updated_at->utc()->format('Ymd\THis\Z'), 'DTSTART:'.$m->starts_at->utc()->format('Ymd\THis\Z'), 'DTEND:'.$m->ends_at->utc()->format('Ymd\THis\Z'), 'SUMMARY:'.$this->text($m->title), 'LOCATION:'.$this->text($m->location ?? ''), 'STATUS:'.($m->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'), 'CLASS:PRIVATE', 'END:VEVENT']);
        }
        $lines[] = 'END:VCALENDAR';
        $out = [];
        foreach ($lines as $line) {
            $first = true;
            while (strlen($line) > ($first ? 75 : 74)) {
                $chunk = mb_strcut($line, 0, $first ? 75 : 74, 'UTF-8');
                $out[] = ($first ? '' : ' ').$chunk;
                $line = substr($line, strlen($chunk));
                $first = false;
            }$out[] = ($first ? '' : ' ').$line;
        }

        return implode("\r\n", $out)."\r\n";
    }
}
