<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Sistema de Gestión de Convenios UNLPam - API REST',
    description: 'API REST institucional para la gestión y seguimiento de convenios de colaboración y pasantías de la Universidad Nacional de La Pampa.',
    contact: new OA\Contact(
        name: 'Facultad de Ingeniería - UNLPam',
        email: 'soporte@ing.unlpam.edu.ar'
    )
)]
#[OA\Server(
    url: 'http://localhost:8000/api',
    description: 'Servidor de Desarrollo Local'
)]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    bearerFormat: 'Sanctum token',
    scheme: 'bearer',
    description: 'Ingrese el token Sanctum obtenido en /v1/auth/login'
)]
#[OA\Tag(name: 'Autenticación', description: 'Endpoints para inicio de sesión, perfil y cierre de sesión')]
#[OA\Tag(name: 'Convenios', description: 'Gestión integral de convenios, fichas, estados y filtros')]
#[OA\Tag(name: 'Unidades', description: 'Unidades académicas y dependencias institucionales')]
abstract class Controller
{
    use AuthorizesRequests;
}
