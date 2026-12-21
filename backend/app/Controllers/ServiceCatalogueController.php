<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ServiceRepository;
use App\Utils\InternalErrorResponder;
use App\Utils\Request;
use App\Utils\Response;
use Throwable;

/**
 * Public read-only controller for the nine approved DGM Facility Services.
 */
final class ServiceCatalogueController
{
    public function __construct(
        private readonly ServiceRepository $repository,
    ) {
    }

    public function index(Request $request): Response
    {
        try {
            $services = $this->repository->listAll();
            return Response::success(
                data: ['services' => $services],
                message: 'Approved service catalogue retrieved successfully.',
                statusCode: 200
            );
        } catch (Throwable $exception) {
            return InternalErrorResponder::respond($exception, __METHOD__);
        }
    }
}
