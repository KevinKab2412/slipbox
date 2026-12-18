<?php

namespace App\Mcp\Tools;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * A Slipbox tool acts as the signed-in user and reaches records only through the same policies as the web
 * app: another user's record reads as not found. Lookups, refusals and validation errors come back as tool
 * errors, so a model can correct its call.
 */
abstract class SlipboxTool extends Tool
{
    /** How many records a list returns unless asked for fewer or more. */
    protected const int DefaultLimit = 50;

    /** The most records one list call returns. */
    protected const int MaxLimit = 200;

    /**
     * Fields the web app's TrimStrings middleware leaves untouched (bootstrap/app.php).
     *
     * @var list<string>
     */
    private const UNTRIMMED = ['quote', 'prefix', 'suffix'];

    /**
     * MCP arguments skip the web middleware that trims strings and turns empty strings into null,
     * so apply the same clean-up before validation.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    private function cleanInput(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->cleanInput($value);

                continue;
            }

            if (is_string($value)) {
                $value = in_array($key, self::UNTRIMMED, true) ? $value : trim($value);
                $input[$key] = $value === '' ? null : $value;
            }
        }

        return $input;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('A signed-in Slipbox account is required.');
        }

        $request->setArguments($this->cleanInput($request->all()));

        try {
            return $this->run($request, $user);
        } catch (ModelNotFoundException) {
            return Response::error('That record was not found. It may have been changed or removed; read it again.');
        }
    }

    abstract protected function run(Request $request, User $user): Response|ResponseFactory;

    /**
     * Validate the action argument and return it.
     *
     * @param  list<string>  $actions
     *
     * @throws ValidationException
     */
    protected function action(Request $request, array $actions): string
    {
        return $request->validate(['action' => ['required', 'string', Rule::in($actions)]])['action'];
    }

    /**
     * Validate an integer id argument and return it.
     *
     * @throws ValidationException
     */
    protected function id(Request $request, string $key = 'id'): int
    {
        return (int) $request->validate([$key => ['required', 'integer', 'min:1']])[$key];
    }

    /**
     * @return array{limit: int, offset: int}
     *
     * @throws ValidationException
     */
    protected function page(Request $request): array
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MaxLimit],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        return [
            'limit' => (int) ($validated['limit'] ?? self::DefaultLimit),
            'offset' => (int) ($validated['offset'] ?? 0),
        ];
    }

    /**
     * Find a record the user may act on, checked by its policy. A missing record and another user's record
     * get the same answer, as in the web app.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @return TModel
     *
     * @throws AuthorizationException
     */
    protected function find(User $user, string $ability, string $class, int $id, string $label): Model
    {
        $record = $class::query()->find($id);

        if (! $record instanceof $class) {
            throw $this->notFound($label, $id);
        }

        $this->authorize($user, $ability, $record, $label, $id);

        return $record;
    }

    /**
     * Find a note of one type that the user may act on.
     *
     * @throws AuthorizationException
     */
    protected function note(User $user, string $ability, int $id, NoteType $type, string $label): Note
    {
        $note = $this->find($user, $ability, Note::class, $id, $label);

        if ($note->type !== $type) {
            throw $this->notFound($label, $id);
        }

        return $note;
    }

    /**
     * @throws AuthorizationException
     */
    protected function authorize(User $user, string $ability, Model $record, string $label, int $id): void
    {
        if (Gate::forUser($user)->denies($ability, $record)) {
            throw $this->notFound($label, $id);
        }
    }

    protected function notFound(string $label, int $id): AuthorizationException
    {
        return new AuthorizationException(ucfirst($label).' '.$id.' was not found.');
    }

    /**
     * Whether the caller confirmed a destructive or bulk change. Only a literal true counts.
     */
    protected function confirmed(Request $request): bool
    {
        return $request->get('confirm') === true;
    }

    /**
     * Refuse a destructive or bulk change that was not confirmed, saying exactly what it would do.
     */
    protected function needsConfirmation(string $wouldDo): Response
    {
        return Response::error('Nothing was changed. This would '.$wouldDo.' Check with Kevin first, then call again with confirm=true.');
    }

    /**
     * Turn resources, enums and dates into plain JSON values.
     *
     * @return array<mixed>
     */
    protected function plain(mixed $value): array
    {
        $decoded = json_decode((string) json_encode($value, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, Type>
     */
    protected function pageSchema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->min(1)->max(self::MaxLimit)->description('How many to return, 1 to '.self::MaxLimit.'. Defaults to '.self::DefaultLimit.'.'),
            'offset' => $schema->integer()->min(0)->description('How many to skip, for the next page.'),
        ];
    }

    protected function confirmSchema(JsonSchema $schema): Type
    {
        return $schema->boolean()->description('Must be true to make the change. Without it nothing changes and the reply says what would happen.');
    }
}
