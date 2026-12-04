<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\PatchUserRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Http\Requests\UserRequest;
use App\Services\CustomerService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Gestiona cuentas de usuario y la emisión y renovación de tokens JWT.
 */
class UserController extends Controller
{
    /**
     * Lista los clientes disponibles para vincular una cuenta.
     *
     * @param CustomerService $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Identificadores y nombres de clientes ordenados por nombre.
     */
    public function customerOptions(CustomerService $customerService): JsonResponse
    {
        try {
            return ApiResponse::success($customerService->options(), 'Customers retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Lista todas las cuentas de usuario o la página solicitada.
     *
     * @param CatalogIndexRequest $request     Página y tamaño de página opcionales.
     * @param UserService         $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Catálogo completo o página de usuarios.
     */
    public function index(CatalogIndexRequest $request, UserService $userService): JsonResponse
    {
        try {
            $users = $request->validated() === []
                ? $userService->all()
                : $userService->paginate($request->integer('page', 1), $request->integer('per_page', 15));

            return ApiResponse::success($users, 'Users retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Crea una cuenta con el rol y el cliente que puede asignar el usuario autenticado.
     *
     * @param UserRequest $request     Credenciales y datos de la cuenta.
     * @param UserService $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Cuenta creada con estado HTTP 201.
     */
    public function store(UserRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->create($request->validated(), $request->user());

            return ApiResponse::success($user, 'User created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta la cuenta identificada en la ruta.
     *
     * @param ResourceIdRequest $request     Identificador validado en la URL.
     * @param UserService       $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Datos de la cuenta solicitada.
     */
    public function show(ResourceIdRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($user, 'User retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Actualiza la cuenta mediante PUT con las credenciales validadas.
     *
     * @param ResourceIdRequest $resource    Identificador validado en la URL.
     * @param UserRequest       $request     Credenciales y datos de la cuenta.
     * @param UserService       $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Cuenta actualizada.
     */
    public function update(ResourceIdRequest $resource, UserRequest $request, UserService $userService): JsonResponse
    {
        return $this->updateUser((int) $resource->validated('id'), $request, $userService);
    }

    /**
     * Modifica los campos de la cuenta incluidos en el PATCH.
     *
     * @param ResourceIdRequest $resource    Identificador validado en la URL.
     * @param PatchUserRequest  $request     Campos de la cuenta incluidos en la petición.
     * @param UserService       $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Cuenta con los cambios aplicados.
     */
    public function patch(
        ResourceIdRequest $resource,
        PatchUserRequest $request,
        UserService $userService,
    ): JsonResponse {
        return $this->updateUser((int) $resource->validated('id'), $request, $userService);
    }

    /**
     * Aplica los cambios de la cuenta según las facultades del usuario autenticado.
     *
     * @param int                          $id          Identificador de la cuenta.
     * @param UserRequest|PatchUserRequest $request     Datos validados de la cuenta y usuario autenticado.
     * @param UserService                  $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Cuenta actualizada o error de la operación.
     */
    private function updateUser(int $id, UserRequest|PatchUserRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->update($id, $request->validated(), $request->user());

            return ApiResponse::success($user, 'User updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Elimina la cuenta si el usuario autenticado está autorizado a gestionarla.
     *
     * @param ResourceIdRequest $request     Identificador validado en la URL.
     * @param UserService       $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Confirmación de la eliminación.
     */
    public function destroy(ResourceIdRequest $request, UserService $userService): JsonResponse
    {
        try {
            $userService->delete((int) $request->validated('id'), $request->user());

            return ApiResponse::success(null, 'User deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Autentica las credenciales y emite un token JWT de acceso.
     *
     * @param LoginRequest $request     Credenciales validadas del usuario.
     * @param UserService  $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Token de acceso y datos de sesión con caché deshabilitada.
     */
    public function login(LoginRequest $request, UserService $userService): JsonResponse
    {
        try {
            $data = $userService->login($request->validated());

            return ApiResponse::success($data, 'Signed in')
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Renueva el token JWT recibido en la cabecera de autorización.
     *
     * @param Request     $request     Petición con el token Bearer que se desea renovar.
     * @param UserService $userService Servicio de cuentas y autenticación.
     *
     * @return JsonResponse Nuevo token y datos de sesión con caché deshabilitada.
     */
    public function refresh(Request $request, UserService $userService): JsonResponse
    {
        try {
            $data = $userService->refresh($request->bearerToken());

            return ApiResponse::success($data, 'Token refreshed')
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
