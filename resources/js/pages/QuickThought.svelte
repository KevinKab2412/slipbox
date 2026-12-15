<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { onMount, tick } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { store } from '@/routes/notes/fleeting';

    let body = $state('');
    let field = $state<HTMLTextAreaElement | null>(null);
    let processing = $state(false);
    let error = $state<string | null>(null);
    let saved = $state(false);

    onMount(() => field?.focus());

    function keep(event?: SubmitEvent) {
        event?.preventDefault();

        if (!body.trim() || processing) {
            return;
        }

        error = null;
        saved = false;

        router.post(
            store.url(),
            { body },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => (processing = true),
                onFinish: () => (processing = false),
                onSuccess: () => {
                    body = '';
                    saved = true;
                    void tick().then(() => field?.focus());
                },
                onError: (errors) => (error = errors.body ?? 'Could not keep this thought.'),
            },
        );
    }

    function onkeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            keep();
        }
    }
</script>

<AppHead title="Quick Thought" />

<main class="flex min-h-[100dvh] w-full flex-col bg-background px-5 pt-[calc(env(safe-area-inset-top)+1.5rem)] pb-[calc(env(safe-area-inset-bottom)+1rem)] sm:items-center sm:px-8">
    <div class="mx-auto flex w-full max-w-2xl flex-1 flex-col">
        <header class="mb-6 flex flex-col gap-1.5">
            <h1 class="text-2xl font-semibold tracking-tight">Quick Thought</h1>
            <p class="text-sm text-muted-foreground">Capture it now. Make sense of it later.</p>
        </header>

        <form class="flex flex-1 flex-col gap-4" onsubmit={keep}>
            <textarea
                bind:this={field}
                bind:value={body}
                {onkeydown}
                aria-label="Your thought"
                placeholder="What's on your mind?"
                class="min-h-56 w-full flex-1 resize-none rounded-xl border bg-card p-4 font-serif text-lg leading-7 outline-none placeholder:text-muted-foreground/70 focus-visible:ring-2 focus-visible:ring-ring"
            ></textarea>

            {#if error}
                <p class="text-sm text-destructive" role="alert">{error}</p>
            {:else if saved}
                <p class="text-sm text-muted-foreground" role="status" aria-live="polite">Kept in your Inbox.</p>
            {/if}

            <footer class="flex items-center justify-between gap-4">
                <span class="hidden text-xs text-muted-foreground sm:inline">⌘↵ to keep</span>
                <button
                    type="submit"
                    class="ml-auto flex h-11 min-w-28 items-center justify-center rounded-lg bg-primary px-5 text-sm font-medium text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                    disabled={!body.trim() || processing}
                >
                    {processing ? 'Keeping…' : 'Keep thought'}
                </button>
            </footer>
        </form>
    </div>
</main>
