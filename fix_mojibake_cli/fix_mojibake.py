import os
import argparse
import re
import shutil
import datetime
import sys
import time
import random

# ==========================================
# Configurações e Estado Global
# ==========================================

class SessionStats:
    def __init__(self):
        self.start_time = datetime.datetime.now()
        self.files_scanned = 0
        self.files_changed_count = 0
        self.lines_changed_count = 0
        self.changed_files_list = []
        self.diff_details = [] # Lista de strings com o diff detalhado

stats = SessionStats()

def get_corrections():
    """Retorna dicionário de correções regex."""
    return {
        r'Ã¢': 'â', r'Ã¡': 'á', r'Ã ': 'à', r'Ã£': 'ã',
        r'Ã©': 'é', r'Ãª': 'ê',
        r'Ã­': 'í',
        r'Ã³': 'ó', r'Ãô': 'ô', r'Ãµ': 'õ', # Corrigi Ã´ para Ãô
        r'Ãº': 'ú',
        r'Ã§': 'ç', r'Ã‡': 'Ç',
        r'Ã‰': 'É', r'Ã\x81': 'Á',
        r'Ãš': 'Ú', r'Ã“': 'Ó', r'Ã”': 'Ô', r'Ã•': 'Õ', r'ÃŠ': 'Ê'
    }

# ==========================================
# ASCII Art (Efeito Matrix e Transformação)
# ==========================================

def clear_console():
    """Limpa o console (funciona em diferentes plataformas, mas pode ser limitado em IDEs/ambientes web)."""
    # Usa 'cls' para Windows, 'clear' para Linux/macOS
    os.system('cls' if os.name == 'nt' else 'clear')

def display_header_art(custom_text=None):
    """Simula a correção de encoding com um efeito de Matrix animado, desbugando o título."""
    
    # Texto a ser corrigido/exibido no box
    CLEAN_TEXT = custom_text if custom_text else "SCRIPT DE CORREÇÃO DE ENCODING" 
    PADDING = "  "
    FULL_CLEAN_TEXT = PADDING + CLEAN_TEXT + PADDING
    
    # Se o texto for menor que 35, adiciona espaço para centralizar a caixa
    # O tamanho da caixa interna é 37 (2 + 35)
    BOX_WIDTH = 35 
    if len(CLEAN_TEXT) < BOX_WIDTH:
        # Calcula o padding extra necessário
        diff = BOX_WIDTH - len(CLEAN_TEXT)
        left_pad = " " * (diff // 2)
        right_pad = " " * (diff - (diff // 2))
        FULL_CLEAN_TEXT = left_pad + PADDING + CLEAN_TEXT + PADDING + right_pad

    # Caracteres de lixo para a animação
    junk_chars = "0123456789!@#$%^&*()_+{}[]:;\"'<>,./?|\\~`ÃáàãéêíóôõúçÁÀÃÉÊÍÓÔÕÚÇ"
    
    # Prepara a lista de índices para serem corrigidos de forma aleatória
    indices_to_fix = list(range(len(FULL_CLEAN_TEXT)))
    random.shuffle(indices_to_fix)
    
    # Inicia com o texto completamente ilegível
    current_text_list = [random.choice(junk_chars) for _ in range(len(FULL_CLEAN_TEXT))]

    def generate_frame(text, border_char='-'):
        """Gera um quadro da animação com o texto centralizado."""
        # A largura interna do conteúdo (FULL_CLEAN_TEXT)
        INNER_WIDTH = len(FULL_CLEAN_TEXT) 
        
        header = [
            " " * (INNER_WIDTH + 10), # Linha vazia
            f"       .{border_char * (INNER_WIDTH + 2)}.",
            f"       | {text} |",
            f"       '{border_char * (INNER_WIDTH + 2)}'",
            " " * (INNER_WIDTH + 10) # Linha vazia
        ]
        return "\n".join(header)

    # --- Animação ---
    
    num_frames = len(FULL_CLEAN_TEXT)
    
    for i in range(num_frames + 1):
        clear_console()
        
        border = '-'
        text_to_show = ""
        
        if i < num_frames:
            # 1. Fixa um caractere
            index_to_fix = indices_to_fix.pop()
            current_text_list[index_to_fix] = FULL_CLEAN_TEXT[index_to_fix]
            
            # 2. Adiciona um efeito "glitch" em um caractere ainda não corrigido
            unfixed_indices = [idx for idx in range(len(FULL_CLEAN_TEXT)) if current_text_list[idx] != FULL_CLEAN_TEXT[idx]]
            if unfixed_indices and i > 5: # Começa a "glitchar" após alguns quadros
                glitch_index = random.choice(unfixed_indices)
                current_text_list[glitch_index] = random.choice(junk_chars)
            
            text_to_show = "".join(current_text_list)
            
        else:
            # Final frame
            text_to_show = FULL_CLEAN_TEXT
            border = '='
        
        # Imprime o quadro
        print(generate_frame(text_to_show, border_char=border))
        
        if i < num_frames:
            # Protege a animação contra Ctrl+C
            try:
                time.sleep(0.05)
            except KeyboardInterrupt:
                return # Sai da animação sem o traceback
        else:
            time.sleep(0.5) # Pausa no final
            # AQUI: Não chamamos clear_console() para deixar o resultado visível

# ==========================================
# Lógica de Caminhos (Paths)
# ==========================================

def get_backups_root_dir(root_target_path):
    """
    Determina a pasta raiz onde os backups e logs serão armazenados,
    dentro do diretório alvo.
    """
    # Se o alvo é um arquivo, a pasta 'encoding_changes' fica no diretório pai
    if os.path.isfile(root_target_path):
        return os.path.join(os.path.dirname(root_target_path), "encoding_changes")
    # Se o alvo é um diretório, a pasta 'encoding_changes' fica dentro dele
    else:
        return os.path.join(root_target_path, "encoding_changes")

def get_backup_path(filepath, root_target_path):
    """Calcula o caminho completo onde o backup deve ser armazenado/encontrado."""
    backups_root = get_backups_root_dir(root_target_path)
    
    # Se o alvo é um arquivo, o caminho relativo é apenas o nome do arquivo.
    if os.path.isfile(root_target_path):
        rel_path = os.path.basename(filepath)
    # Se o alvo é um diretório, o caminho relativo mantém a estrutura.
    else:
        rel_path = os.path.relpath(filepath, root_target_path)
        
    return os.path.join(backups_root, rel_path)


def create_organized_backup(filepath, root_target_path):
    """Cria backup no diretório alvo/encoding_changes, mantendo a estrutura original."""
    dest_backup_path = get_backup_path(filepath, root_target_path)
    dest_backup_dir = os.path.dirname(dest_backup_path)

    try:
        os.makedirs(dest_backup_dir, exist_ok=True)
        shutil.copy2(filepath, dest_backup_path)
        return dest_backup_path
    except Exception as e:
        print(f"[ERRO BACKUP] Falha ao criar backup de {filepath}: {e}")
        return None

# ==========================================
# Lógica de Log e Relatório
# ==========================================

def generate_log_filename(root_target_path):
    """Cria o nome do arquivo de log com data/hora na pasta de encoding_changes."""
    timestamp = stats.start_time.strftime("%Y-%m-%d_%H-%M-%S")
    backups_root = get_backups_root_dir(root_target_path)
    return os.path.join(backups_root, f"log_mojibake_{timestamp}.txt")

def write_log_report(enable_log, root_target_path):
    """Gera e salva o relatório final de alterações."""
    if not enable_log:
        return
        
    # Garante que a pasta encoding_changes existe antes de tentar escrever o log
    log_dir = get_backups_root_dir(root_target_path)
    os.makedirs(log_dir, exist_ok=True)

    filename = generate_log_filename(root_target_path)
    timestamp_str = stats.start_time.strftime("%d/%m/%Y %H:%M:%S")

    header = (
        f"=======================================================\n"
        f"RELATÓRIO DE CORREÇÃO DE ENCODING\n"
        f"Data da execução: {timestamp_str}\n"
        f"=======================================================\n\n"
        f"RESUMO ESTATÍSTICO:\n"
        f"  - Arquivos Escaneados: {stats.files_scanned}\n"
        f"  - Arquivos Alterados:  {stats.files_changed_count}\n"
        f"  - Total Linhas Modif.: {stats.lines_changed_count}\n\n"
        f"ARQUIVOS AFETADOS:\n"
    )
    
    if stats.changed_files_list:
        for f in stats.changed_files_list:
            header += f"  [X] {f}\n"
    else:
        header += "  (Nenhum arquivo precisou de alteração)\n"

    header += "\n" + ("-" * 60) + "\nDETALHES DAS ALTERAÇÕES (DIFF)\n" + ("-" * 60) + "\n"

    try:
        with open(filename, "w", encoding="utf-8") as f:
            f.write(header)
            if stats.diff_details:
                for detail in stats.diff_details:
                    f.write(detail + "\n")
            else:
                f.write("\nNenhuma alteração realizada.")
        
        print(f"\n[LOG] Relatório completo salvo em: {filename}")
    except Exception as e:
        print(f"[ERRO] Falha ao gravar arquivo de log: {e}")

# ==========================================
# Núcleo de Processamento
# ==========================================

def fix_line_regex(text):
    """Aplica as substituições no texto (linha por linha)."""
    replacements = get_corrections()
    regex = re.compile('|'.join(re.escape(key) for key in replacements.keys()))
    
    def replace_match(match):
        return replacements[match.group(0)]
    
    return regex.sub(replace_match, text)

def restore_backup_mode(root_target_path):
    """
    Restaura arquivos copiando os backups de volta para seus locais originais.
    """
    # Define os diretórios base para a restauração
    if os.path.isfile(root_target_path):
        backups_root = os.path.join(os.path.dirname(root_target_path), "encoding_changes")
        original_base_dir = os.path.dirname(root_target_path)
    else:
        backups_root = os.path.join(root_target_path, "encoding_changes")
        original_base_dir = root_target_path

    if not os.path.exists(backups_root):
        print(f"[AVISO] Pasta de alterações ('encoding_changes') não encontrada: {backups_root}")
        return

    print(f"\n--- INICIANDO RESTAURAÇÃO DE BACKUP em {original_base_dir} ---")
    
    restored_count = 0
    
    for root, _, files in os.walk(backups_root):
        for file in files:
            # Ignora arquivos de log dentro da pasta de alterações
            if file.startswith("log_mojibake_"):
                continue

            backup_file_path = os.path.join(root, file)
            
            # Remove o caminho da pasta encoding_changes para obter o caminho relativo original
            relative_path_to_original = os.path.relpath(backup_file_path, backups_root)
            
            # Mapeia de volta para o caminho original
            original_file_path = os.path.join(original_base_dir, relative_path_to_original)

            try:
                # Copia o backup para o local original
                shutil.copy2(backup_file_path, original_file_path)
                print(f"[RESTAURADO] {original_file_path}")
                restored_count += 1
            except Exception as e:
                print(f"[ERRO RESTORE] Falha ao restaurar {backup_file_path} para {original_file_path}: {e}")

    print(f"\n--- RESTAURAÇÃO CONCLUÍDA. {restored_count} arquivos restaurados. ---")

def process_file(filepath, root_target_path, make_backup):
    """Controla o fluxo de leitura, backup, correção e salvamento."""
    stats.files_scanned += 1
    
    # Leitura (Prioridade Latin-1 para ver o erro)
    lines = []
    try:
        with open(filepath, 'r', encoding='latin-1') as f:
            lines = f.readlines()
    except Exception:
        # Fallback de leitura, embora seja menos provável ver o erro aqui
        try:
            with open(filepath, 'r', encoding='utf-8') as f:
                lines = f.readlines()
        except Exception as e:
            print(f"[ERRO] Leitura falhou: {filepath} - {e}")
            return

    new_lines = []
    file_changes = [] # Armazena diffs deste arquivo
    has_changes = False

    # Processa linha por linha para gerar o diff
    for i, line in enumerate(lines):
        fixed_line = fix_line_regex(line)
        new_lines.append(fixed_line)
        
        if fixed_line != line:
            has_changes = True
            stats.lines_changed_count += 1
            # Limpa quebra de linha para exibição limpa no log
            orig_clean = line.replace('\n', '').replace('\r', '')
            fix_clean = fixed_line.replace('\n', '').replace('\r', '')
            file_changes.append(f"    Linha {i+1}:\n      Antigo: {orig_clean}\n      Novo:   {fix_clean}")

    if has_changes:
        stats.files_changed_count += 1
        stats.changed_files_list.append(filepath)
        
        # Adiciona ao log de detalhes
        stats.diff_details.append(f"ARQUIVO: {filepath}")
        stats.diff_details.extend(file_changes)
        stats.diff_details.append("-" * 30)

        try:
            # 1. Cria Backup Organizado
            if make_backup:
                bkp_path = create_organized_backup(filepath, root_target_path)
                if bkp_path:
                    # Exibe apenas o final do path para não poluir
                    print(f"[BACKUP] Salvo em: ...{bkp_path[-40:]}") 

            # 2. Salva o arquivo corrigido (Mantendo Latin-1)
            with open(filepath, 'w', encoding='latin-1') as f:
                f.writelines(new_lines)
            
            print(f"[CORRIGIDO] {filepath}")
            
        except Exception as e:
            print(f"[ERRO] Falha ao salvar {filepath}: {e}")

# ==========================================
# Interface e Main
# ==========================================

def get_user_input():
    """Interface interativa para modo sem flags."""
    # Chama a função de arte com o título padrão para o modo interativo
    display_header_art() 
    print("\n--- Modo Interativo ---")
    
    path = input("1. Caminho do arquivo ou diretório: ").strip().strip('"').strip("'")
    
    # Pergunta sobre o modo de restauração primeiro
    restore_resp = input("2. Apenas RESTAURAR backups existentes? (s/N): ").lower()
    restore_mode = restore_resp == 's' 

    make_backup = False
    enable_log = False
    
    # Só pergunta sobre backup/log se NÃO for modo restauração
    if not restore_mode:
        # Padrão agora é 'N' (Não) - o usuário deve digitar 's' para Sim
        backup_resp = input("2. Criar backups organizados? (s/N): ").lower()
        make_backup = backup_resp == 's'
        
        # Padrão agora é 'N' (Não) - o usuário deve digitar 's' para Sim
        log_resp = input("3. Gerar Relatório de Log? (s/N): ").lower()
        enable_log = log_resp == 's'

    return path, make_backup, enable_log, restore_mode

def main():
    # --- Configuração do ArgumentParser (documentação do --help) ---
    parser = argparse.ArgumentParser(
        description="Corrige automaticamente caracteres de acentuação ('mojibake') bugados (ex: 'Ã¡' -> 'á') em arquivos de texto.",
        formatter_class=argparse.RawTextHelpFormatter,
        epilog="""
MODOS DE USO:
  1. Modo Interativo (Sem argumentos):
     python fix_mojibake_tool.py
     (O script pedirá o caminho e as opções de forma interativa.)

  2. Modo CLI (Linha de Comando):
     # Corrige arquivos no diretório 'src' com backup e log:
     python fix_mojibake_tool.py src --backup --log

     # Restaura todos os arquivos dentro da pasta 'my_project' a partir dos backups:
     python fix_mojibake_tool.py my_project --restore-backup

OPERAÇÃO DE CORREÇÃO:
O script lê os arquivos (priorizando 'latin-1' para capturar o erro) e substitui
padrões de caracteres bugados (ex: 'Ã§', 'Ã£') pelos seus equivalentes corretos
(ex: 'ç', 'ã'). O arquivo é salvo novamente no local original.

CONFIGURAÇÃO DE ACESSO RÁPIDO (PATH):
Para usar o comando de forma mais fácil (ex: 'fix_mojibake <caminho>'), você
precisa adicionar o diretório deste script ao seu PATH do sistema.

  - Windows: Use o arquivo 'fix_mojibake.bat' (após adicionar a pasta ao PATH).
  - Linux/macOS: Crie um alias ou adicione o diretório do script ao PATH
    e execute via 'python fix_mojibake_tool.py ...'
"""
    )
    parser.add_argument('--path', type=str, help='Caminho do alvo (arquivo ou diretório).')
    parser.add_argument('path_posicional', nargs='?', type=str, help='Caminho opcional posicional (equivalente a --path).')
    parser.add_argument('--backup', action='store_true', help='Cria backups dos arquivos originais antes de alterar. Os backups são salvos em uma pasta '
        'chamada "encoding_changes" no diretório alvo, mantendo a estrutura de pastas.')
    parser.add_argument('--log', action='store_true', help='Gera um relatório detalhado (log) das alterações realizadas, incluindo '
        'um "diff" linha por linha, na pasta "encoding_changes".')
    parser.add_argument('--restore-backup', action='store_true', help='Modo de restauração: Copia os arquivos de backup da pasta "encoding_changes" '
        'de volta para os locais originais, revertendo as alterações.')

    # Verifica argumentos
    is_cli_mode = len(sys.argv) > 1
    
    if is_cli_mode:
        # --- Modo CLI (Flags ou Argumentos Posicionais) ---
        args = parser.parse_args()
        target_path = args.path or args.path_posicional
        make_backup = args.backup
        enable_log = args.log
        restore_mode = args.restore_backup 
        
        if not target_path and (not args.restore_backup or not args.path):
            # Se não houver caminho e não for apenas --help
            parser.print_help()
            sys.exit(1)
        
        # O path pode ser None se o usuário apenas rodar com flags de help/version
        if not target_path:
            return

    else:
        # --- Modo Interativo (Sem Argumentos) ---
        # A animação é mostrada aqui para obter a entrada do usuário
        target_path, make_backup, enable_log, restore_mode = get_user_input()
        
        # LIMPEZA PÓS-INPUT: Remove o header e os prompts antes do processamento
        clear_console() 

    if not os.path.exists(target_path):
        # Limpa o último header para mostrar a mensagem de erro de forma limpa.
        clear_console() 
        print(f"\nERRO: Caminho inexistente: {target_path}")
        # Saída Limpa
        time.sleep(1) 
        clear_console()
        return

    # --- Execução Principal ---

    if restore_mode:
        restore_backup_mode(target_path)
        
        # No modo CLI, não limpamos a tela aqui, apenas no interativo.
        if not is_cli_mode:
            print("\n--- Concluído ---")
            time.sleep(1) 
            clear_console()
        return

    # Se não for restore, inicia o modo de correção
    if not is_cli_mode:
        print("\n--- Iniciando Varredura ---\n")
    
    # Processamento (CORREÇÃO DE ENCODING AQUI)
    if os.path.isfile(target_path):
        process_file(target_path, target_path, make_backup)
    else:
        # Se for um diretório, varre recursivamente
        for root, dirs, files in os.walk(target_path):
            for file in files:
                # Filtro de extensões seguras para texto
                if file.lower().endswith(('.txt', '.csv', '.py', '.js', '.html', '.css', '.json', '.sql', '.md', '.xml', '.php')):
                    full_path = os.path.join(root, file)
                    process_file(full_path, target_path, make_backup)

    # Gera Log Final
    if enable_log:
        write_log_report(enable_log, target_path)
    
    # SAÍDA FINAL: Controla a limpeza da tela e a mensagem de encerramento
    if is_cli_mode: 
        # MODO CLI: A animação só roda AGORA, depois que o trabalho principal está feito.
        display_header_art(custom_text="Encoding Corrigido com Sucesso")
        # Imprime o resumo final abaixo da animação (sem limpar a tela)
        print("\n=======================================================")
        print(f"Processamento concluído. {stats.files_changed_count} arquivos alterados.")
        print("=======================================================")
    else:
        # Modo Interativo (limpa a tela)
        print("\n--- Concluído ---")
        time.sleep(1) 
        clear_console()


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        # Captura Ctrl+C para garantir uma saída limpa sem o traceback do Python.
        print("\n[ENCERRADO] Execução interrompida pelo usuário (Ctrl+C).")
        sys.exit(0)