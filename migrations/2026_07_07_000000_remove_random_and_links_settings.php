<?php

use TryHackX\HomepageBlocks\Service\RemovedSettings;

return RemovedSettings::migration(
    'random_buttons',
    'recaptcha_on_random',
    'recaptcha_points_cost_random',
    'custom_links',
    'custom_links_title',
    'custom_links_css',
);
