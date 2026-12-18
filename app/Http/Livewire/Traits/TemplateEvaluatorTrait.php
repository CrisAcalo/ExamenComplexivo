<?php

namespace App\Http\Livewire\Traits;

trait TemplateEvaluatorTrait
{
    /**
     * Procesa las variables y expresiones en una plantilla de Word de forma segura.
     *
     * @param \PhpOffice\PhpWord\TemplateProcessor $templateProcessor
     * @param array $datosPlanos Arreglo asociativo con todas las variables disponibles.
     */
    public function procesarVariablesYExpresiones($templateProcessor, $datosPlanos)
    {
        // 1. Obtener todas las variables solicitadas en el documento Word.
        $variablesEnTemplate = $templateProcessor->getVariables();

        // 2. Definir funciones personalizadas disponibles en las plantillas
        $datosPlanos['letras'] = function ($numero) {
            if (method_exists($this, 'numeroALetrasConPunto')) {
                return $this->numeroALetrasConPunto($numero);
            }
            return 'ERROR_LETRAS';
        };

        $datosPlanos['redondear'] = function ($numero, $precision = 2) {
            return round($numero, $precision);
        };

        // Extraer las variables localmente para que eval() pueda acceder a ellas por medio de closures si es necesario
        // Pero lo haremos dentro de un bloque seguro y aislado

        $llaves = array_keys($datosPlanos);
        // Ordenar las llaves de mayor a menor longitud para evitar reemplazos parciales incorrectos
        // ej: evitar que 'item1' reemplace dentro de 'item1_nombre'
        usort($llaves, function($a, $b) {
            return strlen($b) - strlen($a);
        });

        // 3. Procesar cada variable encontrada
        foreach ($variablesEnTemplate as $varRaw) {
            $expresionOriginal = trim($varRaw);

            // Limpiar comillas inteligentes y espacios raros insertados por Word (autocorrección)
            $expresionOriginal = str_replace(
                ['‘', '’', '“', '”', '´', '`', '&quot;'],
                ["'", "'", '"', '"', "'", "'", '"'],
                $expresionOriginal
            );
            $expresionOriginal = str_replace("\xC2\xA0", ' ', $expresionOriginal); // Non-breaking space

            // A) Si existe exactamente en los datos planos, es un reemplazo simple.
            if (array_key_exists($expresionOriginal, $datosPlanos)) {
                $valor = $datosPlanos[$expresionOriginal];
                if (!is_callable($valor)) {
                    $templateProcessor->setValue($varRaw, $valor);
                }
                continue;
            }

            // B) Podría ser una expresión matemática, lógica o llamada a función
            // Validar que solo contenga caracteres permitidos
            if (preg_match('/^[a-zA-Z0-9_\s\+\-\*\/\%\>\<\=\!\&\|\?\:\(\)\.\,\'\"]+$/', $expresionOriginal)) {
                $expresionAProceder = $expresionOriginal;

                // Reemplazar variables conocidas por $variable
                foreach ($llaves as $key) {
                    // Usar \b para reemplazar solo palabras completas
                    $expresionAProceder = preg_replace('/\b' . preg_quote($key, '/') . '\b/', '$' . $key, $expresionAProceder);
                }

                // Evaluar la expresión
                try {
                    // Extraer los datos al ámbito de esta iteración
                    extract($datosPlanos);

                    // Supresión de errores temporal en la evaluación por si el usuario escribe mal la sintaxis
                    $resultado = null;
                    try {
                        $resultado = eval("return $expresionAProceder;");
                    } catch (\Throwable $e) {
                        $resultado = 'ERROR_SINTAXIS';
                    }

                    // Si el resultado es válido, reemplazamos
                    if ($resultado !== false && !is_null($resultado) && (is_string($resultado) || is_numeric($resultado) || is_bool($resultado))) {
                        // Si es booleano (ej de un condicional), lo convertimos a string
                        if (is_bool($resultado)) {
                            $resultado = $resultado ? '1' : '0';
                        }
                        $templateProcessor->setValue($varRaw, $resultado);
                    }
                } catch (\Throwable $e) {
                    // Si falla, se ignora o se deja la variable sin tocar para que el usuario note el error de sintaxis
                }
            }
        }
    }
}
