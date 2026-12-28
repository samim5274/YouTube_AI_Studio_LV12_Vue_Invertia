<?php

declare(strict_types=1);

namespace App\Enums;

enum Permission: string
{
    case ViewWorkspace = 'workspace.view';
    case ManageWorkspace = 'workspace.manage';
    case ManageTeam = 'team.manage';
    case ViewAudit = 'audit.view';
    case ViewBilling = 'billing.view';
    case ManageBilling = 'billing.manage';
    case ManageChannels = 'channels.manage';
    case ManageCredentials = 'credentials.manage';
    case ManageAutomation = 'automation.manage';
    case ViewContent = 'content.view';
    case EditContent = 'content.edit';
    case Publish = 'content.publish';
    case ViewAnalytics = 'analytics.view';
    case ManageMcp = 'mcp.manage';
}
