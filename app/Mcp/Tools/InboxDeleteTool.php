<?php

namespace App\Mcp\Tools;

use App\Actions\Inbox\LetGoCapture;
use App\Enums\NoteType;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('inbox_delete')]
#[Description('Let a fleeting note in the Inbox go: delete the capture for good. Only captures still in the Inbox can be let go. Requires confirm=true; without it nothing changes and the reply says what would be deleted.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class InboxDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $id = $this->id($request);
        $capture = $this->note($user, 'delete', $id, NoteType::Fleeting, 'Inbox capture');

        if ($capture->reviewed_at !== null) {
            throw $this->notFound('Inbox capture', $id);
        }

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('permanently delete the Inbox capture '.$id.' "'.Str::limit((string) $capture->body, 80).'". This cannot be undone.');
        }

        app(LetGoCapture::class)->handle($capture);

        return Response::structured(['deleted' => true, 'id' => $id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The capture to let go.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
