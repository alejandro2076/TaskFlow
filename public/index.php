<?php
session_start();
// Redirigir al dashboard si ya está logueado
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskFlow - Sistema de Gestión Colaborativa</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-image: url('../views/img/background4.jpg');
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header */
        .header {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            padding: 20px 0;
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
        }

        .nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
        }

        .logo-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #3300ecff, #5a13d6ff);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
        }

        .logo-text {
            font-size: 28px;
            font-weight: 700;
            color: #4f46e5;
        }

        .nav-links {
            display: flex;
            gap: 30px;
            align-items: center;
        }

        .nav-link {
            color: #6b7280;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
        }

        .nav-link:hover {
            color: #4f46e5;
        }

        .nav-actions {
            display: flex;
            gap: 15px;
        }

        .btn {
            padding: 12px 24px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-outline {
            border: 2px solid #4f46e5;
            color: #4f46e5;
            background: transparent;
        }

        .btn-outline:hover {
            background: #4f46e5;
            color: white;
            transform: translateY(-2px);
        }

        .btn-primary {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            border: none;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(79, 70, 229, 0.3);
        }

        /* Hero Section */
        .hero {
            padding: 180px 0 100px;
            text-align: center;
            background: transparent;
        }

        .hero-title {
            font-size: 3.5em;
            font-weight: 700;
            color: white;
            margin-bottom: 20px;
            line-height: 1.2;
        }

        .hero-subtitle {
            font-size: 1.3em;
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 40px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .hero-actions {
            display: flex;
            gap: 20px;
            justify-content: center;
            margin-bottom: 60px;
        }

        .btn-large {
            padding: 18px 32px;
            font-size: 1.1em;
        }

        /* Features Section */
        .features {
            padding: 100px 0;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 30px 30px 0 0;
        }

        .section-title {
            text-align: center;
            font-size: 2.5em;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 20px;
        }

        .section-subtitle {
            text-align: center;
            font-size: 1.2em;
            color: #6b7280;
            margin-bottom: 60px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            margin-bottom: 60px;
        }

        .feature-card {
            background: white;
            padding: 40px 30px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: all 0.3s ease;
            border: 1px solid #f3f4f6;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
        }

        .feature-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2em;
            margin: 0 auto 25px;
        }

        .feature-title {
            font-size: 1.4em;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 15px;
        }

        .feature-description {
            color: #6b7280;
            line-height: 1.6;
        }

        /* Stats Section */
        .stats {
            padding: 80px 0;
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            text-align: center;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 40px;
        }

        .stat-item {
            padding: 20px;
        }

        .stat-number {
            font-size: 3em;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .stat-label {
            font-size: 1.1em;
            opacity: 0.9;
        }

        /* CTA Section */
        .cta {
            padding: 100px 0;
            background: white;
            text-align: center;
        }

        .cta-title {
            font-size: 2.5em;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 20px;
        }

        .cta-subtitle {
            font-size: 1.2em;
            color: #6b7280;
            margin-bottom: 40px;
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Footer */
        .footer {
            background: #1f2937;
            color: white;
            padding: 60px 0 30px;
        }

        .footer-content {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 40px;
            margin-bottom: 40px;
        }

        .footer-logo {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .footer-description {
            color: #d1d5db;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .footer-heading {
            font-size: 1.1em;
            font-weight: 600;
            margin-bottom: 20px;
            color: white;
        }

        .footer-links {
            list-style: none;
        }

        .footer-link {
            margin-bottom: 12px;
        }

        .footer-link a {
            color: #d1d5db;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer-link a:hover {
            color: white;
        }

        .footer-bottom {
            text-align: center;
            padding-top: 30px;
            border-top: 1px solid #374151;
            color: #9ca3af;
        }

        .social-links {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .social-link {
            width: 40px;
            height: 40px;
            background: #374151;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .social-link:hover {
            background: #4f46e5;
            transform: translateY(-2px);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .nav {
                flex-direction: column;
                gap: 20px;
            }

            .nav-links {
                flex-direction: column;
                gap: 15px;
            }

            .hero-title {
                font-size: 2.5em;
            }

            .hero-subtitle {
                font-size: 1.1em;
            }

            .hero-actions {
                flex-direction: column;
                align-items: center;
            }

            .features-grid {
                grid-template-columns: 1fr;
            }

            .footer-content {
                grid-template-columns: 1fr;
                text-align: center;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .hero-title {
                font-size: 2em;
            }

            .section-title {
                font-size: 2em;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Animations */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .animate-fade-in-up {
            animation: fadeInUp 0.6s ease forwards;
        }

        .delay-100 { animation-delay: 0.1s; opacity: 0; }
        .delay-200 { animation-delay: 0.2s; opacity: 0; }
        .delay-300 { animation-delay: 0.3s; opacity: 0; }
        .delay-400 { animation-delay: 0.4s; opacity: 0; }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="header">
        <div class="container">
            <nav class="nav">
                <a href="#" class="logo">
                    <div class="logo-icon">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div class="logo-text">TaskFlow</div>
                </a>
                
                <div class="nav-links">
                    <a href="#features" class="nav-link">Características</a>
                    <a href="#benefits" class="nav-link">Beneficios</a>
                    <a href="#about" class="nav-link">Acerca de</a>
                </div>
                
                <div class="nav-actions">
                    <a href="login.php" class="btn btn-outline">Iniciar Sesión</a>
                    <a href="register.php" class="btn btn-primary">Registrarse</a>
                </div>
            </nav>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <h1 class="hero-title animate-fade-in-up">
                Gestión de Tareas <br>Colaborativa y Eficiente
            </h1>
            <p class="hero-subtitle animate-fade-in-up delay-100">
                Organiza tus proyectos, asigna tareas y mejora la productividad de tu equipo con nuestro sistema gamificado de gestión de tareas.
            </p>
            <div class="hero-actions animate-fade-in-up delay-200">
                <a href="register.php" class="btn btn-primary btn-large">
                    <i class="fas fa-rocket"></i> Comenzar Gratis
                </a>
                <a href="#features" class="btn btn-outline btn-large">
                    <i class="fas fa-play-circle"></i> Ver Demo
                </a>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="features">
        <div class="container">
            <h2 class="section-title animate-fade-in-up">Características Principales</h2>
            <p class="section-subtitle animate-fade-in-up delay-100">
                Descubre todo lo que TaskFlow puede hacer por tu equipo
            </p>
            
            <div class="features-grid">
                <div class="feature-card animate-fade-in-up delay-200">
                    <div class="feature-icon">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <h3 class="feature-title">Gestión de Tareas</h3>
                    <p class="feature-description">
                        Crea, asigna y realiza seguimiento de tareas con prioridades, fechas límite y descripciones detalladas.
                    </p>
                </div>
                
                <div class="feature-card animate-fade-in-up delay-300">
                    <div class="feature-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3 class="feature-title">Trabajo en Equipo</h3>
                    <p class="feature-description">
                        Crea equipos, asigna miembros y colabora en proyectos de manera eficiente y organizada.
                    </p>
                </div>
                
                <div class="feature-card animate-fade-in-up delay-400">
                    <div class="feature-icon">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <h3 class="feature-title">Gamificación</h3>
                    <p class="feature-description">
                        Sistema de puntos, insignias y ranking que motiva a los miembros del equipo a ser más productivos.
                    </p>
                </div>
                
                <div class="feature-card animate-fade-in-up delay-200">
                    <div class="feature-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3 class="feature-title">Calendario Integrado</h3>
                    <p class="feature-description">
                        Visualiza todas tus tareas y fechas límite en un calendario intuitivo y fácil de usar.
                    </p>
                </div>
                
                <div class="feature-card animate-fade-in-up delay-300">
                    <div class="feature-icon">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <h3 class="feature-title">Estadísticas</h3>
                    <p class="feature-description">
                        Dashboard con métricas de productividad, progreso de proyectos y rendimiento del equipo.
                    </p>
                </div>
                
                <div class="feature-card animate-fade-in-up delay-400">
                    <div class="feature-icon">
                        <i class="fas fa-columns"></i>
                    </div>
                    <h3 class="feature-title">Vista Kanban</h3>
                    <p class="feature-description">
                        Organiza tus tareas en tableros Kanban con arrastrar y soltar para una gestión visual.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="stats">
        <div class="container">
            <div class="stats-grid">
                <div class="stat-item animate-fade-in-up">
                    <div class="stat-number">500+</div>
                    <div class="stat-label">Tareas Gestionadas</div>
                </div>
                <div class="stat-item animate-fade-in-up delay-100">
                    <div class="stat-number">50+</div>
                    <div class="stat-label">Equipos Activos</div>
                </div>
                <div class="stat-item animate-fade-in-up delay-200">
                    <div class="stat-number">95%</div>
                    <div class="stat-label">Tareas Completadas</div>
                </div>
                <div class="stat-item animate-fade-in-up delay-300">
                    <div class="stat-number">24/7</div>
                    <div class="stat-label">Soporte</div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="cta">
        <div class="container">
            <h2 class="cta-title animate-fade-in-up">¿Listo para comenzar?</h2>
            <p class="cta-subtitle animate-fade-in-up delay-100">
                Únete a miles de equipos que ya están mejorando su productividad con TaskFlow
            </p>
            <a href="register.php" class="btn btn-primary btn-large animate-fade-in-up delay-200">
                <i class="fas fa-user-plus"></i> Crear Cuenta Gratis
            </a>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-info">
                    <div class="footer-logo">
                        <div class="logo-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="logo-text">TaskFlow</div>
                    </div>
                    <p class="footer-description">
                        Sistema de gestión colaborativa de tareas diseñado para mejorar la productividad y el trabajo en equipo mediante la gamificación.
                    </p>
                    <div class="social-links">
                        <a href="#" class="social-link">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        <a href="#" class="social-link">
                            <i class="fab fa-twitter"></i>
                        </a>
                        <a href="#" class="social-link">
                            <i class="fab fa-linkedin-in"></i>
                        </a>
                        <a href="#" class="social-link">
                            <i class="fab fa-github"></i>
                        </a>
                    </div>
                </div>
                
                <div class="footer-links">
                    <h3 class="footer-heading">Producto</h3>
                    <ul class="footer-links">
                        <li class="footer-link"><a href="#features">Características</a></li>
                        <li class="footer-link"><a href="#benefits">Beneficios</a></li>
                        <li class="footer-link"><a href="#">Precios</a></li>
                        <li class="footer-link"><a href="#">Demo</a></li>
                    </ul>
                </div>
                
                <div class="footer-links">
                    <h3 class="footer-heading">Compañía</h3>
                    <ul class="footer-links">
                        <li class="footer-link"><a href="../views/acerca.html">Acerca de</a></li>
                    </ul>
                </div>
                
                <div class="footer-links">
                    <h3 class="footer-heading">Legal</h3>
                    <ul class="footer-links">
                        <li class="footer-link"><a href="../views/terms.html">Términos</a></li>
                        <li class="footer-link"><a href="../views/privacy.html">Privacidad</a></li>
                    </ul>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; 2025 TaskFlow. Todos los derechos reservados.</p>
            </div>
        </div>
    </footer>

    <script>
        // Smooth scrolling para enlaces internos
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Animación al hacer scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.animationPlayState = 'running';
                }
            });
        }, observerOptions);

        // Observar elementos con animación
        document.querySelectorAll('.animate-fade-in-up').forEach(el => {
            observer.observe(el);
        });

        // Efecto de parallax en el hero
        window.addEventListener('scroll', () => {
            const scrolled = window.pageYOffset;
            const hero = document.querySelector('.hero');
            if (hero) {
                hero.style.transform = `translateY(${scrolled * 0.5}px)`;
            }
        });
    </script>
</body>
</html>