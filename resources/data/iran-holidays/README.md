# Holiday snapshots

The 1405 and 1406 JSON files contain the holiday dates and Persian titles from
https://www.persian-calendar.com/api/holidays, using the documented response
format at https://www.persian-calendar.com/developers. They provide a fallback
when the server cannot reach the online source. Estimated dates remain marked
and are excluded from imports. These snapshots are not an official publication.
Events on a holiday are combined into its occasion text. Dates without a holiday
event are not imported as holidays.

When refreshing a snapshot, retain the year, month, day, estimate and holiday
event fields. Compare the normalized result with the online source and review
dates against the University of Tehran Calendar Center publication before
committing. Never overwrite existing database dates during import.
