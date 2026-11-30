# PBX timezone data

`timezones.conf.xml` is the public timezone configuration from the existing verified Windows FreeSWITCH 1.11.4 engine, not a runtime upgrade.

- Engine executable SHA256: `b8e1b67d86de9fca27305464147df33a87118f513ed93d82074422eb56ff4cdc`
- Original timezone file SHA256: `b7152409caa897bc3ed313210ded1d2f161e834cb9c65b7bc028a8d2d045c335`
- Original engine path: `conf/autoload_configs/timezones.conf.xml`
- Upstream configuration: https://github.com/signalwire/freeswitch/blob/master/conf/vanilla/autoload_configs/timezones.conf.xml
- Time routing reference: https://developer.signalwire.com/freeswitch/dialplan/time-routing/

The isolated profile embeds this configuration because its own configuration root does not automatically load the engine's vanilla files. Missing timezone data caused native open-hours calls to be routed as closed. Both open and closed paths must pass actual native tests; a default closed result alone does not verify timezone handling. Tehran is `STD-3:30`, without obsolete daylight-saving transitions.
