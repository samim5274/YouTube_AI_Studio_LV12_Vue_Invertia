<?php

use App\Mcp\StudioServer;
use Laravel\Mcp\Facades\Mcp;

// Failed sign-ins are limited per IP address, everything else per workspace.
Mcp::web('/mcp', StudioServer::class)->middleware(['api-token', 'throttle:tenant-api']);
