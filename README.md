# Slipbox

A personal reading and note-taking app built around the Zettelkasten method. Save articles and videos, highlight what matters, and develop those highlights into linked notes written in your own words.

Slipbox is a single-user, self-hosted Laravel app. Your library and notes live in a SQLite database on the machine you run it on.

## How it works

Material moves through the app in the same order the method describes:

1. **Collect.** Save an article or YouTube video by URL, with the "Save to Slipbox" bookmarklet, or by following an RSS or Atom feed.
2. **Read and highlight.** Articles are extracted into a clean reading view. Videos play beside their transcript, which follows along as the video plays.
3. **Capture.** Jot fleeting thoughts into the notes Inbox, then develop them, put them off until later, or turn them into a task.
4. **Develop.** Turn highlights into literature notes on the source, then into atomic notes: one idea each, with a title that states a claim.
5. **Connect.** Link notes together with a reason, place each one in a line of thought, and add entry points to the Index.
6. **Use.** Gather notes, materials and next actions into project notes.

## Features

### Library and feeds

- Save articles by URL. The readable text is extracted and sanitised before it is stored.
- Save YouTube videos with their own caption track as a transcript, fetched through `yt-dlp`.
- Follow RSS and Atom feeds. Slipbox discovers the feed from a site URL and refreshes followed feeds every 30 minutes.
- Act on several feed posts at once, and archive items you are done with.
- Save the page you are on from any browser with the bookmarklet.

### Notes

- Four note types: fleeting, literature, atomic and project.
- Links that carry meaning. A note can sit _up_, _next_ or _same_ relative to another in a line of thought, or connect to it as _supports_, _challenges_, _qualifies_, _extends_ or _parallels_. Connections always record a reason.
- An Index of keywords that gives you ways into the slip-box, plus a view of loose ends.
- Search across notes with ⌘K.
- A Markdown editor built on Tiptap.
- Project notes with ordered actions and attached materials.

### The margin

Each note has a margin: an AI reader that questions what you wrote so you think harder about it. Send it a passage with ⌘↵, ask it something about a selection, or let it leave an occasional nudge while you write. It asks questions and never writes the note for you.

The margin uses the Laravel AI SDK with Anthropic's Claude and needs an `ANTHROPIC_API_KEY`. The rest of the app works without one.

### Access

- Only the email addresses listed in `LOGIN_ALLOWED_EMAILS` can register or sign in.
- Two-factor authentication and passkeys are supported.

## Stack

- Laravel 13 on PHP 8.3 or newer (CI runs on 8.4)
- Inertia v3 and Svelte 5 with TypeScript
- Tailwind CSS 4
- SQLite, with database-backed queues
- Laravel AI SDK, Fortify and Wayfinder
- Pest 5, Pint and Larastan

## Getting started

You need PHP 8.3+, Composer and Node 22+. Install [`yt-dlp`](https://github.com/yt-dlp/yt-dlp) as well if you want YouTube transcripts.

```bash
git clone https://github.com/KevinKab2412/slipbox.git
cd slipbox
composer setup
```

`composer setup` installs PHP and Node dependencies, copies `.env.example` to `.env`, generates the app key, runs migrations and builds the front-end assets.

Then edit `.env`:

| Variable               | Purpose                                                                                                                                                                                       |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `LOGIN_ALLOWED_EMAILS` | Comma-separated emails allowed to register and sign in. **An empty list blocks every sign-in**, so set this first.                                                                            |
| `ANTHROPIC_API_KEY`    | Enables the margin. Optional.                                                                                                                                                                 |
| `YT_DLP_PATH`          | Path to `yt-dlp`. Leave empty to find it on your `PATH` or in `~/.local/bin`.                                                                                                                 |
| `MCP_USER_EMAIL`       | The one account that may connect an agent such as Hermes to the MCP endpoint at `/mcp/slipbox`. It must also be in `LOGIN_ALLOWED_EMAILS` and verified. Leave empty to keep the endpoint off. |
| `PASSPORT_PRIVATE_KEY` | Signs the agents' sign-in tokens. Make a pair with `php artisan passport:keys`, then paste both keys into the environment. Keep the private key secret.                                       |
| `PASSPORT_PUBLIC_KEY`  | Checks those tokens.                                                                                                                                                                          |

Start the app:

```bash
composer run dev
```

This runs the web server, the queue listener, the log viewer and Vite together. Open [http://localhost:8000](http://localhost:8000) and register with an allowed email.

Saved items and feeds are fetched by queued jobs, so the queue listener needs to be running for content to appear. To refresh followed feeds on a schedule, also run the scheduler:

```bash
php artisan schedule:work
```

You can refresh feeds by hand with `php artisan feeds:refresh`, or from the Manage feeds page.

## Connecting an agent

An agent such as Hermes uses Slipbox through the MCP endpoint at `/mcp/slipbox`. It signs in with OAuth
(Laravel Passport), so there is no shared secret to copy around:

1. Point the agent at `https://<your-app>/mcp/slipbox`. Its first request gets a 401 that says where to sign in.
2. The agent registers itself and opens Slipbox in your browser. Sign in as `MCP_USER_EMAIL` and approve it.
3. The agent keeps a token for one hour and renews it for up to 90 days while it stays in use.

Only agents that receive the sign-in callback on their own machine (`http://127.0.0.1` or
`http://localhost`) can register. To disconnect every agent at once, for example after losing a laptop, run
`php artisan mcp:revoke`.

## Tests and checks

```bash
composer test          # Pint, PHPStan and the Pest suite
composer ci:check      # the above plus front-end lint and type checks
```

Run a single test with `php artisan test --filter=<name>`.
