import flet as ft

def main(page: ft.Page):
    page.title = "Login Animado"
    page.window_width = 400
    page.window_height = 650
    page.bgcolor = "#1a1e26"
    
    # Usamos strings en lugar de ft.MainAxisAlignment para evitar errores
    page.vertical_alignment = "center"
    page.horizontal_alignment = "center"

    # --- ELEMENTOS DEL MUÑECO ---
    
    # Ojos sencillos
    ojo_izq = ft.Container(bgcolor="white", width=35, height=40, border_radius=20, content=ft.Container(bgcolor="black", width=10, height=10, border_radius=5))
    ojo_der = ft.Container(bgcolor="white", width=35, height=40, border_radius=20, content=ft.Container(bgcolor="black", width=10, height=10, border_radius=5))

    # Cuerpo del personaje (Quitamos el degradado para evitar errores de Alignment)
    avatar = ft.Container(
        content=ft.Row([ojo_izq, ojo_der], alignment="center", spacing=10),
        width=150,
        height=150,
        border_radius=75,
        bgcolor="#ff9f43", # Color sólido más seguro
        alignment=ft.alignment.center,
        animate=ft.animation.Animation(600, "bounceOut"),
    )

    # Las manos
    mano_izq = ft.Container(
        width=45, height=50, bgcolor="#ffb86c", border_radius=15,
        offset=ft.transform.Offset(0, 0.6),
        animate_offset=ft.animation.Animation(500, "decelerate"),
    )
    mano_der = ft.Container(
        width=45, height=50, bgcolor="#ffb86c", border_radius=15,
        offset=ft.transform.Offset(0, 0.6),
        animate_offset=ft.animation.Animation(500, "decelerate"),
    )

    # --- FUNCIONES DE ANIMACIÓN ---

    def tapar_ojos(e):
        mano_izq.offset = ft.transform.Offset(0.4, -1.1)
        mano_der.offset = ft.transform.Offset(-0.4, -1.1)
        ojo_izq.height = 10
        ojo_der.height = 10
        page.update()

    def destapar_ojos(e):
        mano_izq.offset = ft.transform.Offset(0, 0.6)
        mano_der.offset = ft.transform.Offset(0, 0.6)
        ojo_izq.height = 40
        ojo_der.height = 40
        page.update()

    # --- FORMULARIO ---

    txt_user = ft.TextField(label="Usuario", width=300)
    
    txt_pass = ft.TextField(
        label="Contraseña",
        password=True,
        can_reveal_password=True,
        width=300,
        on_focus=tapar_ojos,
        on_blur=destapar_ojos,
    )

    # --- CONSTRUCCIÓN DE LA INTERFAZ ---
    
    page.add(
        ft.Container(
            content=ft.Column([
                ft.Stack([
                    avatar,
                    ft.Row([mano_izq, mano_der], alignment="spaceBetween", width=150)
                ], width=150, height=150),
                ft.Text("Bienvenido", size=28, weight="bold"),
                txt_user,
                txt_pass,
                ft.ElevatedButton("ENTRAR", width=300, bgcolor="#4a90e2", color="white")
            ], horizontal_alignment="center", spacing=20),
            bgcolor="#2a313d",
            padding=40,
            border_radius=30,
        )
    )

ft.app(target=main)