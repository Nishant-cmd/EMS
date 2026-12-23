<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class EmployeeController extends Controller
{
    /**
     * Display a paginated, searchable, filterable list of employees.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->query('per_page', 15);
        $status = $request->query('status');
        $includeInactive = $request->boolean('include_inactive');

        $query = Employee::query();

        if ($includeInactive || $status === EmployeeStatus::Inactive->value) {
            $query->withTrashed();
        }

        $employees = $query
            ->filter($request->only(['search', 'department', 'designation', 'status']))
            ->latest('id')
            ->paginate($perPage);

        return EmployeeResource::collection($employees);
    }

    /**
     * Store a newly created employee.
     */
    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] ??= EmployeeStatus::Active->value;

        $employee = Employee::create($data);

        return EmployeeResource::make($employee)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Display the specified employee.
     */
    public function show(Employee $employee): EmployeeResource
    {
        return EmployeeResource::make($employee);
    }

    /**
     * Update the specified employee.
     */
    public function update(UpdateEmployeeRequest $request, Employee $employee): EmployeeResource
    {
        $employee->update($request->validated());

        return EmployeeResource::make($employee);
    }

    /**
     * Deactivate (soft-delete) the specified employee.
     */
    public function deactivate(Employee $employee): EmployeeResource
    {
        $employee->status = EmployeeStatus::Inactive;
        $employee->save();
        $employee->delete();

        return EmployeeResource::make($employee)->additional([
            'message' => 'Employee deactivated.',
        ]);
    }

    /**
     * Reactivate (restore) a soft-deleted employee.
     */
    public function reactivate(Employee $employee): EmployeeResource
    {
        $employee->restore();
        $employee->status = EmployeeStatus::Active;
        $employee->save();

        return EmployeeResource::make($employee)->additional([
            'message' => 'Employee reactivated.',
        ]);
    }

    /**
     * Permanently delete the specified employee.
     */
    public function destroy(Employee $employee): JsonResponse
    {
        $employee->forceDelete();

        return response()->json([
            'message' => 'Employee deleted.',
        ]);
    }
}
