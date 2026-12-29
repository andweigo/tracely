<?php

// Runs before every page: holds the request while backend-entrypoint.sh is still setting up.
while (file_exists('/tmp/tracely-setup-running')) {
    usleep(200000);
    clearstatcache();
}
