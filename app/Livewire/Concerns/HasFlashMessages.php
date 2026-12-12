<?php

namespace App\Livewire\Concerns;

use App\Exceptions\BusinessRuleException;

trait HasFlashMessages
{
    public ?string $flashSuccess = null;

    public ?string $flashError = null;

    protected function success(string $message): void
    {
        $this->flashError = null;
        $this->flashSuccess = $message;
    }

    protected function failure(string $message): void
    {
        $this->flashSuccess = null;
        $this->flashError = $message;
    }

    /** Ejecuta una acción y convierte las reglas de negocio rotas en un mensaje de error. */
    protected function attempt(callable $action, ?string $successMessage = null): bool
    {
        try {
            $action();
        } catch (BusinessRuleException $e) {
            $this->failure($e->getMessage());

            return false;
        }

        if ($successMessage) {
            $this->success($successMessage);
        }

        return true;
    }
}
