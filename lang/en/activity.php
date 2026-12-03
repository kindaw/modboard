<?php

// Texts for the Modboard events in a server's activity log. The panel looks events up as
// activity.<event with ":" as "."> (server:modboard.apply -> activity.server.modboard.apply), in its own
// lang files, which a plugin can't reach. ModboardPluginProvider copies these lines there at boot.
// Keys here are the event names without the "server:modboard." prefix. Placeholders are the event's properties.

return [

    'apply' => 'Applied the Modboard mod list (:added added, :changed changed, :removed removed)',
    'force-apply' => 'Started a Modboard force apply (:mode)',

];
