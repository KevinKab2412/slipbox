<script module lang="ts">
    import { edit } from '@/routes/profile';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
    import {
        destroy as revokeShortcutToken,
        download as downloadShortcut,
        store as createShortcutToken,
    } from '@/actions/App/Http/Controllers/Settings/ShortcutController';
    import AppHead from '@/components/AppHead.svelte';
    import DeleteUser from '@/components/DeleteUser.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import Bookmarklet from '@/components/reader/Bookmarklet.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { bookmarkletCode } from '@/lib/bookmarklet';
    import { send } from '@/routes/verification';

    let {
        hasShortcutToken,
        shortcutSaveUrl,
        bookmarklet,
    }: {
        hasShortcutToken: boolean;
        shortcutSaveUrl: string;
        bookmarklet: string;
    } = $props();

    const user = $derived(page.props.auth.user);
    const shortcutToken = $derived(page.flash.shortcutToken);
    const setupCode = $derived(
        typeof shortcutToken === 'string'
            ? `${shortcutSaveUrl}|${shortcutToken}`
            : null,
    );
    const bookmarkAddress = $derived(bookmarkletCode(bookmarklet));

    async function copySetupCode() {
        if (!setupCode) return;

        try {
            await navigator.clipboard.writeText(setupCode);
            toast.success('Setup code copied.');
        } catch {
            toast.error('Select the setup code and copy it.');
        }
    }

    async function copyBookmarkAddress() {
        try {
            await navigator.clipboard.writeText(bookmarkAddress);
            toast.success('Bookmark address copied.');
        } catch {
            toast.error('Select the bookmark address and copy it.');
        }
    }
</script>

<AppHead title="Profile settings" />

<h1 class="sr-only">Profile settings</h1>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Profile"
        description="Update your name and email address"
    />

    <Form
        {...ProfileController.update.form()}
        class="space-y-6"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    value={user.name}
                    required
                    autocomplete="name"
                    placeholder="Full name"
                />
                <InputError class="mt-2" message={errors.name} />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    class="mt-1 block w-full"
                    value={user.email}
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError class="mt-2" message={errors.email} />
            </div>

            {#if Boolean(page.props.mustVerifyEmail) && !user.email_verified_at}
                <div>
                    <p class="-mt-4 text-sm text-muted-foreground">
                        Your email address is unverified.
                        <TextLink href={send()} as="button">
                            Click here to re-send the verification email.
                        </TextLink>
                    </p>

                    {#if page.props.status === 'verification-link-sent'}
                        <div class="mt-2 text-sm font-medium text-green-600">
                            A new verification link has been sent to your email
                            address.
                        </div>
                    {/if}
                </div>
            {/if}

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="update-profile-button">Save</Button
                >
            </div>
        {/snippet}
    </Form>
</div>

{#if user.email_verified_at}
    <section class="flex flex-col gap-4">
        <Heading
            variant="small"
            title="Browser bookmark"
            description="Save the page you are on from any browser."
        />

        <Bookmarklet saveUrl={bookmarklet} />

        <div class="grid gap-2">
            <Label for="bookmark-address">Bookmark address</Label>
            <Input
                id="bookmark-address"
                value={bookmarkAddress}
                readonly
                class="font-mono"
            />
            <p class="text-sm text-muted-foreground">
                If you can't drag the button, add a bookmark by hand and paste
                this as its address.
            </p>
            <div>
                <Button variant="outline" onclick={copyBookmarkAddress}>
                    Copy bookmark address
                </Button>
            </div>
        </div>
    </section>

    <section class="flex flex-col gap-4">
        <Heading
            variant="small"
            title="Save to Slipbox"
            description="Save links from the iPhone share sheet."
        />

        {#if setupCode}
            <div class="grid gap-2">
                <Label for="shortcut-setup-code">Shortcut setup code</Label>
                <Input
                    id="shortcut-setup-code"
                    value={setupCode}
                    readonly
                    class="font-mono"
                />
                <p class="text-sm text-muted-foreground">
                    Copy this code, open the shortcut on your iPhone, and paste
                    it when asked. The code appears once.
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button onclick={copySetupCode}>Copy setup code</Button>
                    <Button asChild variant="outline">
                        {#snippet children({ class: buttonClass })}
                            <a
                                class={buttonClass}
                                href={downloadShortcut.url()}>Download shortcut</a
                            >
                        {/snippet}
                    </Button>
                </div>
            </div>
        {:else}
            {#if hasShortcutToken}
                <p class="text-sm text-muted-foreground">
                    Generating a new code disconnects your current shortcut.
                </p>
            {/if}
            <Form {...createShortcutToken.form()} options={{ preserveScroll: true }}>
                {#snippet children({ processing })}
                    <Button type="submit" disabled={processing}>
                        {hasShortcutToken ? 'Generate new setup code' : 'Generate setup code'}
                    </Button>
                {/snippet}
            </Form>
        {/if}

        {#if hasShortcutToken}
            <Form {...revokeShortcutToken.form()} options={{ preserveScroll: true }}>
                {#snippet children({ processing })}
                    <Button type="submit" variant="outline" disabled={processing}>
                        Revoke shortcut access
                    </Button>
                {/snippet}
            </Form>
        {/if}
    </section>
{/if}

<DeleteUser />
