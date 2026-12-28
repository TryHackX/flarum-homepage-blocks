<?php

use TryHackX\HomepageBlocks\Service\RemovedSettings;

return RemovedSettings::migration(
    'recaptcha_enabled',
    'recaptcha_version',
    'recaptcha_site_key',
    'recaptcha_secret_key',
    'recaptcha_on_stats',
    'recaptcha_on_external_stats',
    'recaptcha_on_search',
    'recaptcha_v3_threshold',
    'recaptcha_points_enforcement',
);
