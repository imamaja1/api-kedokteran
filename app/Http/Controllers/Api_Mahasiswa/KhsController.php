<?php

namespace App\Http\Controllers\Api_Mahasiswa;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Service\ServiceKHS;
use App\Service\ServiceKuisioner;

class KhsController extends Controller
{
    public function khs(Request $request){
        $request->validate([
            'semester'       => 'sometimes|nullable|integer',
        ]);

        $semester = $request->query('semester') !== null ? (int) $request->query('semester') : null;

        $nim = Auth::guard('mahasiswa_web')->user()->nim;

        if ($blocked = (new ServiceKuisioner())->checkAksesNilaiResponse($nim, $semester)) {
            return $blocked;
        }

        return (new ServiceKHS())->getKHSMhs($nim, $semester);
    }
}
