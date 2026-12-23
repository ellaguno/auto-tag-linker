# Auto Tag Linker

Plugin de WordPress que convierte en enlaces las palabras de tus entradas que coinciden con tus etiquetas o con una lista de palabras personalizada. Los enlaces se agregan al mostrar la entrada: el contenido guardado no se modifica.

## Características

- Enlaza palabras con el archivo de su etiqueta.
- Lista personalizada `palabra|URL` (sin URL, enlaza a la búsqueda interna).
- Límite de enlaces por palabra o etiqueta en cada entrada.
- Lista negra, tipos de contenido habilitados y desactivación por entrada.
- CSS personalizado y apertura opcional en ventana nueva.
- Funciona con palabras acentuadas y prioriza las etiquetas más largas.
- No toca enlaces existentes, bloques de código, scripts, estilos ni atributos HTML.

## Instalación

1. Sube la carpeta `auto-tag-linker` a `/wp-content/plugins/` o instala el ZIP desde Plugins → Añadir nuevo.
2. Actívalo y configúralo en **Ajustes → Auto Tag Linker**.

Ejemplo de lista personalizada:

```
WordPress|https://wordpress.org
PHP|https://php.net
JavaScript
```

## Desarrollo

```bash
bin/build-zip.sh   # genera dist/auto-tag-linker-<versión>.zip
```

El script comprueba que la versión de la cabecera, la constante y el `Stable tag` del readme coincidan. Los recursos para WordPress.org (icono, banner y capturas) están en `.wordpress-org/` y se suben a la carpeta `assets/` del SVN.

Requisitos: WordPress 5.0+ y PHP 7.0+.

## Apoya este proyecto

☕ Si este proyecto te sirve, puedes apoyarlo: [cómprame un café](https://buymeacoffee.com/ellaguno).

## Licencia

GPL v2 o posterior. Autor: Eduardo Llaguno — [sesolibre.com](https://sesolibre.com)
