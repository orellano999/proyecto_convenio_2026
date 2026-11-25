<?php

namespace App\Http\Controllers\Api;

use App\Enums\AgreementStatus;
use App\Http\Controllers\Controller;
use App\Models\Agreement;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class AlertController extends Controller
{
    #[OA\Get(path: '/v1/alerts', tags: ['Avisos'], summary: 'Avisos automáticos de convenios autorizados', description: 'Consulta paginada por convenio. Incluye revisiones pendientes para revisores y administración, historial de cambios de estado y preavisos/vencimientos de instrumentos firmados. Se calcula al consultar, sin correo ni push.', security: [['bearerAuth' => []]], responses: [new OA\Response(response: 200, description: 'data: avisos con agreement_id, code, title, instrument_type, type, message y relevant_date; current_page y last_page'), new OA\Response(response: 401, description: 'Autenticación requerida')])]
    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $user = $request->user();
        $today = CarbonImmutable::today('America/Argentina/Buenos_Aires')->toDateString();
        $records = Agreement::query()->forUser($user)->with(['type', 'transitions'])->orderByDesc('updated_at')->orderByDesc('id')->paginate(25);
        $alerts = [];
        foreach ($records as $agreement) {
            $base = ['agreement_id' => $agreement->id, 'code' => $agreement->code, 'title' => $agreement->title, 'instrument_type' => $agreement->type->name];
            if ($agreement->status === AgreementStatus::Review && ($user->isAdmin() || $user->isRevisor())) {
                $alerts[] = $base + ['type' => 'review', 'message' => 'Revisión pendiente para los revisores autorizados de la unidad.', 'relevant_date' => null];
            }
            if ($agreement->status === AgreementStatus::Signed && $agreement->expires_at !== null) {
                $expiry = $agreement->expires_at->format('Y-m-d');
                if ($expiry <= $today || ($agreement->notice_at !== null && $agreement->notice_at->format('Y-m-d') <= $today)) {
                    $alerts[] = $base + ['type' => 'expiry', 'message' => $expiry < $today ? 'Plazo vencido: pendiente de confirmación administrativa.' : ($expiry === $today ? 'Vence hoy; todavía está vigente.' : 'Ingresó en el período de preaviso.'), 'relevant_date' => $expiry];
                }
            }
            foreach ($agreement->transitions as $transition) {
                $alerts[] = $base + ['type' => 'status', 'message' => 'Cambio de estado: '.$transition->from_status->label().' → '.$transition->to_status->label(), 'relevant_date' => $transition->created_at->toDateString()];
            }
        }

        return response()->json(['data' => $alerts, 'current_page' => $records->currentPage(), 'last_page' => $records->lastPage()]);
    }
}
