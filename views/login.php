<?php require_once 'config.php'; ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso a AXA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f5f5f5;
            min-height: 100vh;
            margin: 0;
            padding: 0;
        }

        .login-page {
            display: flex;
            min-height: 100vh;
        }

        .login-left {
            width: 50%;
            background: linear-gradient(135deg, #004b8d 0%, #0066cc 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            clip-path: polygon(0 0, 85% 0, 100% 100%, 0 100%);
        }

        .login-left::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('img/diseño1.jpg') no-repeat center center;
            background-size: cover;
            z-index: 1;
        }


        .login-right {
            width: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3rem;
            background: #f5f5f5;
        }


        .login-container {
            background: white;
            border-radius: 10px;
            padding: 3rem;
            width: 100%;
            max-width: 450px;
            text-align: left;
        }

        .login-header {
            margin-bottom: 2.5rem;
        }

        .login-header h1 {
            color: #004b8d;
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .login-header p {
            color: #666;
            font-size: 1rem;
        }

        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-danger {
            background: #fed7d7;
            color: #c53030;
            border: 1px solid #feb2b2;
        }

        .alert i {
            font-size: 1.2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #004b8d;
            font-weight: 600;
        }

        .form-group input {
            width: 100%;
            padding: 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
        }

        .form-group input:focus {
            outline: none;
            border-color: #004b8d;
            background: white;
            box-shadow: 0 0 0 2px rgba(0, 75, 141, 0.1);
        }

        .login-button {
            width: 100%;
            padding: 1rem;
            background: linear-gradient(135deg, #004b8d, #003366);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .login-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 75, 141, 0.3);
            background: linear-gradient(135deg, #003366, #002244);
        }

        .login-button:active {
            transform: translateY(0);
        }

        .login-footer {
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e2e8f0;
        }

        .login-footer p {
            color: #718096;
            font-size: 0.9rem;
        }

        .login-footer i {
            color: #004b8d;
            margin-right: 0.5rem;
        }

        @media (max-width: 768px) {
            .login-page {
                flex-direction: column;
            }

            .login-left {
                width: 100%;
                height: 40vh;
            }

            .login-right {
                width: 100%;
                padding: 2rem;
            }


            .login-container {
                max-width: 100%;
                padding: 2.5rem 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-page">
        <!-- Sección Izquierda con Imagen -->
        <div class="login-left">
            <!-- <img src="img/diseño1.jpg" alt="imagen"> -->
        </div>
        
        <!-- Sección Derecha con Formulario -->
        <div class="login-right">
            <div class="login-container">
                <div class="login-header">
                    <h1>Iniciar Sesión</h1>
                    <p>Bienvenido </p>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="index.php?action=login">
                    <div class="form-group">
                        <label for="usuario">
                            <i class="fas fa-user"></i>
                            Usuario
                        </label>
                        <input type="text" id="usuario" name="usuario" placeholder="Enter Your Email" required value="<?php echo htmlspecialchars($_POST['usuario'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="contrasena">
                            <i class="fas fa-lock"></i>
                            Contraseña
                        </label>
                        <input type="password" id="contrasena" name="contrasena" placeholder="Enter Password" required>
                    </div>
                    
                    <button type="submit" class="login-button">
                        <i class="fas fa-sign-in-alt"></i>
                        SIGN IN
                    </button>
                </form>
                
                <div class="login-footer">
                    <p>
                        <i class="fas fa-shield-alt"></i>
                        Sistema seguro y confidencial
                    </p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
