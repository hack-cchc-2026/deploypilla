<?php
namespace App\Controllers;

use App\Models\ConfiguracionAgenteModel;

class ConfiguracionAgenteController extends BaseController
{
    public function index(): void
    {
        $this->response->success((new ConfiguracionAgenteModel())->obtener());
    }

    public function update(): void
    {
        try {
            $this->response->success((new ConfiguracionAgenteModel())->guardar(
                (array) $this->request->getBody(), $this->getUserId()
            ));
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), 422);
        }
    }
}
