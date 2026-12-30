<script lang="ts">
    import MenuIcon from "@lucide/svelte/icons/menu";
    import XIcon from "@lucide/svelte/icons/x";
    import ChevronLeftIcon from "@lucide/svelte/icons/chevron-left";
    import ChevronRightIcon from "@lucide/svelte/icons/chevron-right";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import { Kbd } from "#lib/components/ui/kbd/index.ts";
    import * as Avatar from "#lib/components/ui/avatar/index.ts";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import * as Sheet from "#lib/components/ui/sheet/index.ts";
    import * as Sidebar from "#lib/components/ui/sidebar/index.ts";
    import { Alert, AlertDescription, AlertTitle } from "#lib/components/ui/alert/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Button } from "#lib/components/ui/button/index.ts";
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { appRoutes } from "#lib/routes.ts";
    import { requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { localized, translate } from "#lib/i18n/localize.ts";
    import MonitoringSearch from "#lib/components/MonitoringSearch.svelte";
    import AppearanceSelector from "#lib/components/AppearanceSelector.svelte";
    import LocaleSelector from "#lib/components/LocaleSelector.svelte";
    import NavIcon, { type NavIconName } from "#lib/components/NavIcon.svelte";
    import type { FirstPartySession } from "#lib/api/models.ts";
    import type { Snippet } from "svelte";

    interface NavigationItem {
        href: string;
        icon: NavIconName;
        label: string;
    }

    interface Props {
        session: FirstPartySession;
        currentPath: string;
        children?: Snippet;
        onSignOut?: () => void | Promise<void>;
    }

    const operations: NavigationItem[] = [
        { href: appRoutes.monitorings, icon: "monitoring", label: "Monitorings" },
        { href: appRoutes.monitoringGroups, icon: "group", label: "Monitoring groups" },
        { href: appRoutes.statusPages, icon: "file", label: "Status pages" },
        { href: appRoutes.incidents, icon: "chart", label: "Incidents" },
        { href: appRoutes.maintenance, icon: "wrench", label: "Maintenance" },
    ];
    const collaboration: NavigationItem[] = [{ href: appRoutes.teams, icon: "team", label: "Teams" }];
    const administration: NavigationItem[] = [
        { href: appRoutes.adminDashboard, icon: "dashboard", label: "Dashboard" },
        { href: appRoutes.adminUsers, icon: "users", label: "Users" },
        { href: appRoutes.adminPackages, icon: "package", label: "Packages" },
        { href: appRoutes.adminInstances, icon: "archive", label: "Server instances" },
        { href: appRoutes.adminApi, icon: "api", label: "API access" },
        { href: appRoutes.adminActivityLogs, icon: "activity", label: "Activity logs" },
    ];

    let { session, currentPath, children, onSignOut }: Props = $props();
    let appearanceOpen = $state(false);
    let collapsed = $state(false);
    let isMobileViewport = $state(false);
    let localeOpen = $state(false);
    let mobileOpen = $state(false);
    let monitoringSearchOpen = $state(false);
    let unreadNotificationCount = $state(0);
    let demoNoticeVisible = $state(false);
    let expandedSections = $state<Record<string, boolean>>({ Operations: true, Collaboration: true, Administration: true });

    const collapseStorageKey = "webguard.sidebar.collapsed";
    const notificationCountEvent = "webguard:notifications-count";
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);
    const compact = $derived(collapsed && !isMobileViewport);
    const isAdmin = $derived(session.user.role === "admin");

    function setUnreadNotificationCount(value: unknown): void {
        if (typeof value === "number" && Number.isFinite(value) && value >= 0) {
            unreadNotificationCount = Math.floor(value);
        }
    }

    function handleNotificationCountEvent(event: Event): void {
        setUnreadNotificationCount((event as CustomEvent<number>).detail);
    }

    onMount(() => {
        void requestFirstPartyApi<unknown, { unread_count: number }>("/api/notifications?limit=1&show_read=0")
            .then((payload) => setUnreadNotificationCount(payload.meta?.unread_count))
            .catch(() => undefined);

        window.addEventListener(notificationCountEvent, handleNotificationCountEvent);
        collapsed = localStorage.getItem(collapseStorageKey) === "true";
        const demoNoticeKey = "webguard.demo-notice.dismissed";
        demoNoticeVisible = session.user.role === "demo" && sessionStorage.getItem(demoNoticeKey) !== "true";
        const mediaQuery = window.matchMedia("(max-width: 54rem)");
        const syncViewport = (): void => {
            isMobileViewport = mediaQuery.matches;

            if (!isMobileViewport) {
                mobileOpen = false;
            }
        };

        syncViewport();
        mediaQuery.addEventListener("change", syncViewport);

        return () => {
            mediaQuery.removeEventListener("change", syncViewport);
            window.removeEventListener(notificationCountEvent, handleNotificationCountEvent);
        };
    });

    $effect(() => {
        if (!isMobileViewport || !mobileOpen) {
            return;
        }

        document.documentElement.dataset.mobileNavigationOpen = "true";

        return () => delete document.documentElement.dataset.mobileNavigationOpen;
    });

    function setCollapsed(value: boolean): void {
        collapsed = value;
        localStorage.setItem(collapseStorageKey, String(collapsed));
    }

    function dismissDemoNotice(): void {
        demoNoticeVisible = false;
        sessionStorage.setItem("webguard.demo-notice.dismissed", "true");
    }

    function isActive(href: string): boolean {
        return currentPath === href || (href !== appRoutes.dashboard && href !== appRoutes.adminDashboard && currentPath.startsWith(`${href}/`));
    }

    function navigationSectionId(label: string): string {
        return `navigation-${label.toLowerCase()}`;
    }

    function closeMobileNavigation(): void {
        mobileOpen = false;
    }

    function openMonitoringSearch(): void {
        closeMobileNavigation();
        monitoringSearchOpen = true;
    }
</script>
<MonitoringSearch bind:open={monitoringSearchOpen} isAdmin={isAdmin} canCreateMonitoring canManageMaintenance />

<Sidebar.Provider open={!collapsed} onOpenChange={(open) => setCollapsed(!open)}>
    <div class={`min-h-screen w-full min-w-0 transition-[padding] duration-150 motion-reduce:transition-none ${collapsed ? "pl-[5.5rem] max-[54rem]:pl-0" : "pl-60 max-[54rem]:pl-0"}`}>
        {#if !isMobileViewport}
            <Sidebar.Root collapsible="none" class={`fixed inset-y-0 left-0 z-20 border-r border-wg-border transition-[width] duration-150 max-[54rem]:hidden ${collapsed ? "w-[5.5rem]" : "w-60"}`}>
                <Sidebar.Root as="aside" collapsible="none" variant="navigation" id="app-navigation" class="w-full" aria-label="Application navigation">{@render Navigation()}</Sidebar.Root>
            </Sidebar.Root>
        {/if}

        <Sheet.Root bind:open={mobileOpen}>
            <header>
                <Sidebar.Header variant="bar" inert={mobileOpen} class="hidden min-h-16 items-center justify-between px-4 max-[54rem]:flex">
                    <a class="flex items-center gap-3 font-semibold no-underline" href={appRoutes.dashboard} aria-label="WebGuard dashboard"><img class="size-9 rounded-lg bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" /><span>WebGuard</span></a>
                    <Button variant="ghost" class="ml-auto mr-2 size-9 min-h-9 border-wg-border p-0" aria-label="Search monitorings" aria-haspopup="dialog" onclick={openMonitoringSearch}><NavIcon name="search" /></Button>
                    <Sheet.Trigger>
                        {#snippet child({ props })}
                        <Button {...props} variant="ghost" class="size-9 min-h-9 border-wg-border p-0" aria-controls="app-navigation" aria-expanded={mobileOpen} aria-label="Toggle navigation"><MenuIcon class="size-[18px]" /></Button>
                        {/snippet}
                    </Sheet.Trigger>
                </Sidebar.Header>
            </header>
            {#if isMobileViewport}
                <!-- Keep the controlled element mounted and let the mobile-navigation dataset own the scroll lock. -->
                <Sheet.Content side="left" id="app-navigation" forceMount preventScroll={false} showCloseButton={false}
                    class="hidden border-wg-border p-0 data-[side=left]:w-[min(18rem,calc(100vw_-_3.5rem))] data-[state=open]:flex"
                    inert={isMobileViewport && !mobileOpen} aria-describedby={undefined} portalProps={{ to: "#localized-app" }}
                    onCloseAutoFocus={(event) => { if (monitoringSearchOpen) event.preventDefault(); }}>
                    <Sheet.Title class="sr-only">Application navigation</Sheet.Title>
                    <Sidebar.Root collapsible="none" variant="navigation" class="min-h-0 w-auto">{@render Navigation()}</Sidebar.Root>
                </Sheet.Content>
            {/if}
        </Sheet.Root>

        <main id="main-content" tabindex="-1" inert={mobileOpen} class="min-w-0 outline-none">
            {#if demoNoticeVisible}
                <div class="mx-auto w-full max-w-[76rem] px-4 pt-4 sm:px-8">
                    <Alert class="relative border-wg-border pr-12">
                        <AlertTitle>{text("Shared demo workspace")}</AlertTitle>
                        <AlertDescription>{text("Changes reset every hour. Do not enter personal data.")}</AlertDescription>
                        <Button variant="ghost" class="absolute right-2 top-2 size-8 min-h-8 p-0" type="button" aria-label={text("Dismiss demo notice")} onclick={dismissDemoNotice}><XIcon class="size-4" /></Button>
                    </Alert>
                </div>
            {/if}
            {@render children?.()}
        </main>
    </div>
</Sidebar.Provider>

{#snippet Navigation()}
    <header>
        <Sidebar.Header class={compact ? "flex min-h-16 flex-row items-center justify-center gap-1 px-1.5" : "flex min-h-16 flex-row items-center justify-between gap-2 px-3.5"}>
            <a class="flex min-w-0 items-center gap-3 font-semibold no-underline" href={appRoutes.dashboard} aria-label="WebGuard dashboard" onclick={closeMobileNavigation}>
                <img class="size-9 shrink-0 rounded-lg bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" />
                <span class={compact ? "sr-only" : "transition-opacity duration-100 max-[54rem]:not-sr-only"}>WebGuard</span>
            </a>
            <Button variant="ghost" class="grid size-9 min-h-9 shrink-0 place-items-center p-0 max-[54rem]:hidden" type="button" aria-label={compact ? "Expand sidebar" : "Collapse sidebar"} title={compact ? "Expand sidebar" : "Collapse sidebar"} onclick={() => setCollapsed(!collapsed)}>
                {#if compact}<ChevronRightIcon class="size-4" />{:else}<ChevronLeftIcon class="size-4" />{/if}
            </Button>
            {#if isMobileViewport}
                <Sheet.Close>
                    {#snippet child({ props })}
                        <Button {...props} variant="ghost" class="size-10 min-h-10 shrink-0 p-0" aria-label="Close navigation"><XIcon class="size-[18px]" /></Button>
                    {/snippet}
                </Sheet.Close>
            {/if}
        </Sidebar.Header>
    </header>

    <Sidebar.Content class="px-3 py-3">
        <nav aria-label="Primary navigation">
            <Sidebar.MenuButton class={`wg-control mb-2 min-h-9 rounded-control border border-wg-border text-sm text-wg-text-muted hover:bg-wg-surface-muted hover:text-wg-text ${compact ? "justify-center px-0" : "gap-3 px-3"}`}
                aria-keyshortcuts="Meta+K" aria-haspopup="dialog"
                tooltipContent={compact ? "Search monitorings" : undefined} tooltipContentProps={{ role: "tooltip", portalProps: { to: "#localized-app" } }} onclick={openMonitoringSearch}>
                <NavIcon name="search" />
                <span class={compact ? "sr-only" : "min-w-0 flex-1 text-left"}>Search</span>
                {#if !compact}<Kbd class="h-auto min-w-0 shrink-0 rounded border border-wg-border bg-wg-surface-muted px-1 font-mono text-xs font-normal text-wg-text-muted" aria-hidden="true">⌘K</Kbd>{/if}
            </Sidebar.MenuButton>
            <Sidebar.Menu class="gap-0">
                {@render NavItem({ href: appRoutes.dashboard, icon: "home", label: "Dashboard" })}
                {@render NavItem({ href: appRoutes.notifications, icon: "bell", label: "Notifications" })}
            </Sidebar.Menu>
            {@render NavSection("Operations", operations)}
            {@render NavSection("Collaboration", collaboration)}
            {#if isAdmin}{@render NavSection("Administration", administration)}{/if}
        </nav>
    </Sidebar.Content>

    <Sidebar.Footer class="relative grid gap-2 p-3">
        <Separator class="absolute inset-x-0 top-0 bg-wg-border" />
        <div class="flex items-center gap-2">
            <AppearanceSelector initialTheme={session.user.theme} bind:open={appearanceOpen} onOpen={() => (localeOpen = false)} />
            <LocaleSelector initialLocale={session.user.locale} bind:open={localeOpen} onOpen={() => (appearanceOpen = false)} />
        </div>
        <DropdownMenu.Root>
            <DropdownMenu.Trigger>
                {#snippet child({ props })}
                    <Sidebar.MenuButton {...props} class={`min-h-9 cursor-pointer rounded-control border border-wg-border text-sm text-wg-text ${compact ? "justify-center px-0" : "gap-2 px-2"}`} title="Account menu">
                        <Avatar.Root class="size-7 shrink-0" aria-hidden="true"><Avatar.Fallback class="bg-wg-surface-muted text-wg-text">{session.user.name.slice(0, 1).toUpperCase()}</Avatar.Fallback></Avatar.Root>
                        <span class={compact ? "sr-only" : ""}>{session.user.name}</span>
                        {#if !compact}<ChevronDownIcon class="ml-auto size-4 shrink-0" aria-hidden="true" />{/if}
                    </Sidebar.MenuButton>
                {/snippet}
            </DropdownMenu.Trigger>
            <DropdownMenu.Content side={compact ? "right" : "top"} portalProps={{ to: "#localized-app", disabled: isMobileViewport }} aria-label="Account menu">
                <DropdownMenu.Group>
                    <DropdownMenu.Item>
                        {#snippet child({ props })}
                            <a {...props} href={appRoutes.profile} aria-current={isActive(appRoutes.profile) ? "page" : undefined} onclick={closeMobileNavigation}>Profile</a>
                        {/snippet}
                    </DropdownMenu.Item>
                    <DropdownMenu.Item onSelect={() => onSignOut?.()}>Sign out</DropdownMenu.Item>
                </DropdownMenu.Group>
            </DropdownMenu.Content>
        </DropdownMenu.Root>
    </Sidebar.Footer>
{/snippet}

{#snippet NavSection(label: string, items: NavigationItem[])}
    <Sidebar.Group class="mt-5 p-0" aria-label={label}>
        <button type="button" class={`flex min-h-9 w-full cursor-pointer items-center rounded-control px-3 text-left text-xs font-medium text-wg-text-muted hover:bg-wg-surface-muted hover:text-wg-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus ${compact ? "justify-center px-0" : "justify-between"}`} aria-expanded={expandedSections[label]} aria-controls={navigationSectionId(label)} onclick={() => (expandedSections[label] = !expandedSections[label])}>
            <span class={compact ? "sr-only" : "text-xs"}>{label}</span>
            <ChevronDownIcon class={`size-4 transition-transform duration-150 motion-reduce:transition-none ${expandedSections[label] ? "rotate-0" : "-rotate-90"}`} aria-hidden="true" />
        </button>
        <Sidebar.Menu id={navigationSectionId(label)} class={expandedSections[label] ? "gap-0" : "hidden gap-0"}>
            {#each items as item (item.href)}{@render NavItem(item)}{/each}
        </Sidebar.Menu>
    </Sidebar.Group>
{/snippet}

{#snippet NavItem(item: NavigationItem)}
    {@const notifications = item.href === appRoutes.notifications}
    {@const label = notifications && unreadNotificationCount > 0 ? localized("Notifications, :count unread", { count: formatNumber(unreadNotificationCount) }, page.data.locale, page.data.messages) : item.label}
    <Sidebar.MenuItem>
        <Sidebar.MenuButton isActive={isActive(item.href)} data-active={isActive(item.href) ? "true" : undefined} tooltipContent={compact ? label : undefined}
            tooltipContentProps={{ role: "tooltip", portalProps: { to: "#localized-app" } }}
            class={`mt-1 min-h-9 overflow-visible rounded-control border border-transparent text-sm font-medium text-wg-text-muted no-underline transition-colors duration-150 hover:border-wg-border hover:bg-wg-surface-muted hover:text-wg-text data-active:border-transparent data-active:bg-wg-surface-selected data-active:text-wg-text data-active:hover:bg-wg-surface-selected ${compact ? "justify-center px-0" : "gap-3 px-3"}`}>
            {#snippet child({ props })}
                <a {...props} href={item.href} aria-current={isActive(item.href) ? "page" : undefined} onclick={closeMobileNavigation}>
                    <span class={`relative grid size-5 shrink-0 place-items-center ${isActive(item.href) ? "text-wg-accent" : ""}`}>
                        <NavIcon name={item.icon} />
                        {#if notifications && unreadNotificationCount > 0 && compact}<span class="absolute right-0 top-0 size-1.5 rounded-full bg-wg-accent" aria-hidden="true"></span>{/if}
                    </span>
                    <span class={compact ? "sr-only" : ""}>{item.label}</span>
                    {#if notifications && unreadNotificationCount > 0 && !compact}<Badge variant="neutral" class="ml-auto h-5 min-w-5 justify-center rounded px-1 font-mono text-[0.6875rem] font-medium tabular-nums" aria-hidden="true">{unreadNotificationCount > 99 ? `${formatNumber(99)}+` : formatNumber(unreadNotificationCount)}</Badge>{/if}
                    {#if notifications && unreadNotificationCount > 0}<span class="sr-only">{localized(", :count unread", { count: formatNumber(unreadNotificationCount) }, page.data.locale, page.data.messages)}</span>{/if}
                </a>
            {/snippet}
        </Sidebar.MenuButton>
    </Sidebar.MenuItem>
{/snippet}
