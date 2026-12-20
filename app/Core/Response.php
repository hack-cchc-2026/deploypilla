<?php
/**
 * SGR - Objeto Response
 * Encapsula la respuesta HTTP saliente.
 */

namespace App\Core;

class Response
{
    private int $statusCode = 200;
    private array $headers = [];
    private string $body = '';

    /**
     * Establecer código de estado HTTP
     */
    public function setStatusCode(int $code): self
    {
        $this->statusCode = $code;
        return $this;
    }

    /**
     * Agregar header a la respuesta
     */
    public function setHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    /**
     * Enviar respuesta JSON
     */
    public function json(array $data, int $statusCode = null): void
    {
        if ($statusCode !== null) {
            $this->statusCode = $statusCode;
        }

        $this->setHeader('Content-Type', 'application/json; charset=utf-8');
        $this->body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->send();
    }

    /**
     * Respuesta de éxito estándar
     */
    public function success(mixed $data = null, string $message = 'OK', int $statusCode = 200): void
    {
        $response = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $response['data'] = $data;
        }

        $this->json($response, $statusCode);
    }

    /**
     * Respuesta de error estándar
     */
    public function error(string $message, int $statusCode = 400, array $errors = []): void
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $response['errors'] = $errors;
        }

        $this->json($response, $statusCode);
    }

    /**
     * Respuesta 401 - No autenticado
     */
    public function unauthorized(string $message = 'No autenticado'): void
    {
        $this->error($message, 401);
    }

    /**
     * Respuesta 403 - Sin permisos
     */
    public function forbidden(string $message = 'Acceso denegado'): void
    {
        $this->error($message, 403);
    }

    /**
     * Respuesta 404 - No encontrado
     */
    public function notFound(string $message = 'Recurso no encontrado'): void
    {
        $this->error($message, 404);
    }

    /**
     * Respuesta 500 - Error interno
     */
    public function internalError(string $message = 'Error interno del servidor'): void
    {
        $this->error($message, 500);
    }

    /**
     * Renderizar una vista PHP
     * 
     * @param string $view Ruta relativa de la vista (sin extensión)
     * @param array $data Variables a pasar a la vista
     * @param int|null $statusCode Código HTTP opcional (default: 200)
     */
    public function view(string $view, array $data = [], ?int $statusCode = null): void
    {
        if ($statusCode !== null) {
            $this->statusCode = $statusCode;
        }
        $viewFile = BASE_PATH . '/app/Views/' . str_replace('.', '/', $view) . '.php';

        if (!file_exists($viewFile)) {
            $this->notFound("Vista no encontrada: {$view}");
            return;
        }

        // Extraer variables para la vista
        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = ob_get_clean();

        $this->setHeader('Content-Type', 'text/html; charset=utf-8');
        $this->body = $content;
        $this->send();
    }

    /**
     * Enviar un archivo binario (adjunto almacenado)
     *
     * @param string $contenido Bytes del archivo
     * @param string $tipo      Content-Type real (p. ej. application/pdf)
     * @param string|null $nombre Nombre original para Content-Disposition (se sanea)
     * @param bool $inline      true = mostrar en el navegador, false = forzar descarga
     */
    public function binary(string $contenido, string $tipo, ?string $nombre = null, bool $inline = true): void
    {
        $this->setHeader('Content-Type', $tipo);
        $this->setHeader('Content-Length', (string) strlen($contenido));
        $this->setHeader('X-Content-Type-Options', 'nosniff');
        if ($nombre !== null) {
            $seguro = preg_replace('/[^\p{L}\p{N} ._\-]/u', '', $nombre) ?? 'archivo';
            $seguro = trim(str_replace('"', '', $seguro)) ?: 'archivo';
            $this->setHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . $seguro . '"');
        }
        $this->body = $contenido;
        $this->send();
    }

    /**
     * Redireccionar
     */
    public function redirect(string $url, int $statusCode = 302): void
    {
        $this->statusCode = $statusCode;
        $this->setHeader('Location', $url);
        $this->send();
    }

    /**
     * Enviar la respuesta al cliente
     */
    public function send(): void
    {
        // Código de estado
        http_response_code($this->statusCode);

        // Headers
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        // Body
        echo $this->body;
        exit;
    }
}
