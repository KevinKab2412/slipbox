<?php

namespace App\Actions\Projects;

use App\Models\ProjectMaterial;

/**
 * Takes a note or source out of a project's materials. The note or source itself stays.
 */
class RemoveProjectMaterial
{
    public function handle(ProjectMaterial $material): void
    {
        $material->delete();
    }
}
