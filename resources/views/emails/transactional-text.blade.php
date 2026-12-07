
@if($kind === 'coupon_email_otp')
Verifica tu correo para usar un cupón

Ingresa este código en el checkout: {{ $data['otp'] }}
Vence en 10 minutos. Si no solicitaste este mensaje, ignóralo.

@elseif($kind === 'verify_email')
¡¡¡SUUUUUUUUUUUPER!!! 🤖🔥⭐

¡¡HEY, {{ $data['name'] ?? 'futuro nakama' }}!!

¿QUÉ TENEMOS AQUÍÍÍ?!! 🔧💥

¡Parece que un nuevo nakama está a punto de unirse a nuestra tripulación!

¡Y ESO ES ABSOLUTAMENTE SUUUUPER! 🚀

Pero, ¡ALTO AHÍ, HERMANO! ✋

Antes de zarpar hacia un océano lleno de mangas, figuras y tesoros legendarios, tenemos que comprobar que este correo realmente te pertenece.

¡ES HORA DE ACTIVAR LOS MOTORES! ⚙️🔥

👇 ¡PULSA ESTE ENLACE Y CONFIRMA TU CORREO!

{{ $data['url'] }}

⏰ ¡OJO, NAKAMA!
Este enlace solo estará disponible durante {{ (int) config('auth.verification.expire', 60) }} minutos.

¡Así que no te quedes mirando el horizonte!

¿No fuiste tú quien se registró? ¡Entonces ignora este mensaje y sigue navegando tranquilamente!

━━━━━━━━━━━━━━━━━━━━

🏴‍☠️ ¡LA TRIPULACIÓN TE ESPERA!

¡Prepárate para encontrar tesoros increíbles, vivir aventuras y llevar tu colección al SIGUIENTE NIVEL!

¡¡¡BIENVENIDO A SHOP D. NAKAMA!!!

¡¡¡SUUUUUUUUUUUUUPER!!! 🤖🔥

Con toda la energía de la tripulación,
⚓ Shop D. Nakama

@elseif($kind === 'password_reset')
¡¡¡SUUUUUUPER EMERGENCIA, NAKAMA!!! 🚨🤖

¡HEY, {{ $data['name'] ?? 'nakama' }}!

¡FRANKY AL RESCATE! 🔧💥

¿Olvidaste tu contraseña?

¡¡NOOOOO HAY PROBLEMA!!

¡Hasta los mejores navegantes pierden el rumbo de vez en cuando!

¡Pero tranquilo, porque tenemos las herramientas necesarias para poner tu barco nuevamente en marcha! ⚙️🔥

👇 ¡PULSA AQUÍ PARA CREAR UNA NUEVA CONTRASEÑA!

{{ $data['url'] }}

🔒 ¡ATENCIÓN, NAKAMA!

Si no solicitaste este cambio, simplemente ignora este mensaje. ¡No necesitas hacer nada más!

¡Tu seguridad es tan importante como proteger el Thousand Sunny!

¡¡¡SIGUE NAVEGANDO CON ESTILO!!!

¡¡¡SUUUUUUUUPER!!! ⭐🤖

⚓ Shop D. Nakama

@else
¡¡¡SUUUUUUPER NOTICIAS DESDE EL BARCO!!! 🚢🔥

¡HEY, {{ $data['name'] ?? 'nakama' }}!

¡TENEMOS NOVEDADES SOBRE TU TESORO! 📦💥

{{ $data['heading'] ?? 'Actualización de tu pedido' }}

{{ $data['message'] ?? 'Tenemos una actualización sobre tu pedido.' }}

@if(!empty($data['number']))
━━━━━━━━━━━━━━━━━━━━

📦 ¡DATOS DE TU TESORO!

🏴‍☠️ Pedido: {{ $data['number'] }}

@if(array_key_exists('total', $data) && $data['total'] !== null)
Productos: ${{ number_format((float) ($data['subtotal'] ?? 0), 0, ',', '.') }}
Envío:
@if(($data['shipping_payment_method'] ?? null) === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)
Por pagar
@else
${{ number_format((float) ($data['shipping_cost'] ?? 0), 0, ',', '.') }}
@endif
@if(($data['shipping_payment_method'] ?? null) === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)
Empresa de transporte: {{ $data['shipping_carrier_label'] ?? 'No registrado' }}
@endif
{{ !empty($data['coupon_code']) ? 'Descuento ('.$data['coupon_code'].')' : 'Descuentos' }}: −${{ number_format((float) ($data['discount_total'] ?? 0), 0, ',', '.') }}
{{ ($data['shipping_payment_method'] ?? null) === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY ? 'Importe de productos en Shop D. Nakama' : 'Total del pedido' }}: ${{ number_format((float) $data['total'], 0, ',', '.') }}
@if(($data['shipping_payment_method'] ?? null) === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)
El importe del pedido corresponde a los productos. El transporte se paga directamente a la empresa transportista al recibir o retirar el pedido.
@endif
@endif

🚢 Estado: {{ $data['status'] ?? 'En actualización' }}

💰 Pago: {{ $data['payment_status'] ?? 'En actualización' }}

━━━━━━━━━━━━━━━━━━━━
@endif

¡Nuestra tripulación está trabajando a toda máquina para que tu aventura sea INCREÍBLE! 🔧⚙️

¡Mantente atento a las próximas novedades!

@if(!empty($data['order_url']))
Consulta tu pedido mediante este enlace privado (vence en 90 días):
{{ $data['order_url'] }}
No lo compartas con otras personas.
@endif

¡¡¡MUCHAS GRACIAS POR CONFIAR EN NOSOTROS, NAKAMA!!!

¡¡¡SUUUUUUUUUUUUPER!!! 🤖🔥⭐

Con toda la energía de la tripulación,
⚓ Shop D. Nakama
@endif
