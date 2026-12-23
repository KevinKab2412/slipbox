<script lang="ts">
    import Bookmark from '@lucide/svelte/icons/bookmark';
    import { bookmarkletCode } from '@/lib/bookmarklet';

    let { saveUrl }: { saveUrl: string } = $props();

    const code = $derived(bookmarkletCode(saveUrl));
</script>

<div class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
    <a
        href={code}
        class="inline-flex items-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground"
        onclick={(event) => event.preventDefault()}
        title="Drag me to your bookmarks bar"
    >
        <Bookmark class="size-3.5" /> Save to Slipbox
    </a>
    <span>Drag this button to your bookmarks bar. Click it on any page or YouTube video to save it here in one click.</span>
</div>
