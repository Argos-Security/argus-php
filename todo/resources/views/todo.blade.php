<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Argos Todo - Secured by Argos-PHP</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #0a0a0a;
            --card-bg: #161615;
            --text-primary: #ededec;
            --text-secondary: #a1a09a;
            --accent: #f53003;
            --accent-glow: rgba(245, 48, 3, 0.3);
            --border: #3e3e3a;
            --success: #10b981;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Outfit', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-primary);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
            overflow: hidden;
        }

        .container {
            width: 100%;
            max-width: 500px;
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: 24px;
            padding: 40px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5), 0 0 0 1px var(--border);
            position: relative;
            z-index: 1;
            backdrop-filter: blur(10px);
        }

        .container::before {
            content: '';
            position: absolute;
            top: -2px;
            left: -2px;
            right: -2px;
            bottom: -2px;
            background: linear-gradient(45deg, var(--accent), transparent, var(--accent));
            border-radius: 26px;
            z-index: -1;
            opacity: 0.1;
        }

        h1 {
            font-size: 32px;
            font-weight: 600;
            margin-bottom: 8px;
            letter-spacing: -1px;
            background: linear-gradient(to right, #fff, #a1a09a);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .subtitle {
            color: var(--text-secondary);
            font-size: 14px;
            margin-bottom: 32px;
        }

        .input-group {
            display: flex;
            gap: 12px;
            margin-bottom: 32px;
        }

        input {
            flex: 1;
            background: #0f0f0f;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 12px 16px;
            color: white;
            font-size: 15px;
            transition: all 0.2s;
            outline: none;
        }

        input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 4px var(--accent-glow);
        }

        button.add-btn {
            background: var(--accent);
            color: white;
            border: none;
            border-radius: 12px;
            padding: 0 24px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        button.add-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px var(--accent-glow);
        }

        ul {
            list-style: none;
        }

        li {
            background: #1a1a19;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s;
            animation: slideIn 0.4s ease-out;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        li:hover {
            border-color: #555;
            background: #20201f;
        }

        .todo-content {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .checkbox {
            width: 20px;
            height: 20px;
            border: 2px solid var(--border);
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }

        li.completed .checkbox {
            background: var(--success);
            border-color: var(--success);
        }

        li.completed .checkbox::after {
            content: '✓';
            color: white;
            font-size: 12px;
            font-weight: bold;
        }

        li.completed span {
            text-decoration: line-through;
            color: var(--text-secondary);
        }

        .status-badge {
            font-size: 10px;
            text-transform: uppercase;
            padding: 2px 8px;
            border-radius: 100px;
            background: rgba(245, 48, 3, 0.1);
            color: var(--accent);
            border: 1px solid var(--accent);
            font-weight: bold;
        }

        /* Loading Spinner */
        .loader {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.1);
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            display: none;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .shield-icon {
            position: absolute;
            top: 40px;
            right: 40px;
            opacity: 0.2;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="shield-icon">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
        </div>
        <h1>Secured Tasks</h1>
        <p class="subtitle">Protected by Argos-PHP Real-time Intrusion Prevention</p>

        <div class="input-group">
            <input type="text" id="todoInput" placeholder="Add a new secure task..." onkeypress="if(event.key === 'Enter') addTodo()">
            <button class="add-btn" onclick="addTodo()">
                <span id="btnText">Add</span>
                <div class="loader" id="btnLoader"></div>
            </button>
        </div>

        <ul id="todoList">
            <!-- Todos will be loaded here -->
        </ul>
    </div>

    <script>
        const API_BASE = '/api/todos';

        async function fetchTodos() {
            const res = await fetch(API_BASE);
            const data = await res.json();
            renderTodos(data);
        }

        function renderTodos(todos) {
            const list = document.getElementById('todoList');
            list.innerHTML = '';
            todos.forEach(todo => {
                const li = document.createElement('li');
                if (todo.completed) li.classList.add('completed');
                
                li.innerHTML = `
                    <div class="todo-content">
                        <div class="checkbox" onclick="toggleTodo(${todo.id})"></div>
                        <span>${todo.text}</span>
                    </div>
                    <div class="status-badge">Argos Protected</div>
                `;
                list.appendChild(li);
            });
        }

        async function addTodo() {
            const input = document.getElementById('todoInput');
            const text = input.value.trim();
            if (!text) return;

            const btnText = document.getElementById('btnText');
            const btnLoader = document.getElementById('btnLoader');
            
            btnText.style.display = 'none';
            btnLoader.style.display = 'block';

            try {
                const res = await fetch(API_BASE, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ text })
                });

                if (res.status === 403) {
                    alert('Blocked by Argos Security: Potential threat detected in your input.');
                } else if (res.ok) {
                    input.value = '';
                    await fetchTodos();
                }
            } catch (err) {
                console.error(err);
            } finally {
                btnText.style.display = 'block';
                btnLoader.style.display = 'none';
            }
        }

        async function toggleTodo(id) {
            await fetch(`${API_BASE}/${id}/toggle`, { method: 'PATCH' });
            await fetchTodos();
        }

        // Initial load
        fetchTodos();
    </script>
</body>
</html>
