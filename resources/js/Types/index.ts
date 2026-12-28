export type Permission =
    | 'workspace.view' | 'workspace.manage' | 'team.manage' | 'audit.view' | 'billing.view' | 'billing.manage' | 'channels.manage'
    | 'credentials.manage' | 'automation.manage' | 'content.view' | 'content.edit' | 'content.publish' | 'analytics.view' | 'mcp.manage';
export type Role = 'owner' | 'admin' | 'editor' | 'analyst' | 'viewer';
export type VideoFormat = 'long' | 'short';
export type Interval = 'monthly' | 'annual';
export type StageName = 'research' | 'script' | 'voice' | 'visuals' | 'render' | 'thumbnail' | 'metadata' | 'quality' | 'publish' | 'confirm';

export interface AuthUser { id: number; name: string; email: string; verified: boolean; is_super_admin: boolean; two_factor: boolean }
export interface CurrentWorkspace {
    id: string; name: string; role: Role; permissions: Permission[]; credits: number; plan: string | null; subscription_status: string | null; usable: boolean;
}
export interface SharedProps {
    appName: string;
    auth: { user: AuthUser | null };
    workspace: CurrentWorkspace | null;
    workspaces: Option[];
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

export interface Option { id: string; name: string }
export interface TitledOption { id: string; title: string }
export interface Paginated<T> { data: T[]; current_page: number; last_page: number; total: number; prev_page_url: string | null; next_page_url: string | null }

export interface Plan {
    id: string; code: string; name: string; description: string | null; currency: string; monthly_price_minor: number; annual_price_minor: number; trial_days: number;
    max_channels: number; max_members: number; daily_video_limit: number; monthly_credits: number; storage_limit_mb: number; max_video_duration_seconds: number;
    max_concurrent_jobs: number; analytics_access: boolean; mcp_access: boolean; allowed_providers: string[] | null; features: string[] | null; is_active: boolean; sort_order: number;
}

export interface StageState { stage: StageName; status: string; progress: number; attempts: number; error: string | null }
export interface ProjectRow {
    id: string; title: string; format: VideoFormat; status: string; stage: StageName | null; channel: string | null; failure: string | null; failure_code: string | null; created_at: string | null; stages: StageState[];
}
export interface Publication {
    id: string; project_id: string; status: string; youtube_video_id: string | null; youtube_url: string | null; publish_at: string | null; published_at: string | null; error: string | null;
}
export interface Channel { id: string; youtube_id: string; title: string; thumbnail_url: string | null; status: string; last_error: string | null }
export type Usage = Record<string, number>;
