# **🔧 fix\_mojibake\_tool: Ferramenta de Correção de Encoding**

fix\_mojibake\_tool.py é uma ferramenta de linha de comando (CLI) desenvolvida para resolver o problema de "mojibake" (caracteres bugados) que ocorre frequentemente em arquivos de texto (como código-fonte, CSVs, logs) quando eles são salvos em um encoding incorreto, mas contêm dados que deveriam estar em utf-8.

O problema clássico é a visualização de acentos e cedilhas como sequências de caracteres estranhos, como Ã£, Ã§, Ã¡, etc.

## **✨ Características Principais**

* **Correção Automática:** Substitui mais de 10 padrões de erro de acentuação (ex: Ã§ por ç) usando expressões regulares.  
* **Processamento em Massa:** Varre diretórios recursivamente para corrigir múltiplos arquivos.  
* **Modo Interativo/CLI:** Pode ser executado com *flags* (CLI) ou em um modo interativo.  
* **Backup Seguro (--backup):** Cria cópias de segurança organizadas antes de qualquer alteração.  
* **Restauração Fácil (--restore-backup):** Permite reverter todas as alterações a partir dos backups.  
* **Relatório Detalhado (--log):** Gera um arquivo de log com um "diff" linha por linha de todas as correções.

## **🚀 Como Usar**

### **Pré-requisitos**

Você precisa ter o Python 3 instalado no seu sistema.

### **Instalação e Configuração (PATH)**

Para rodar a ferramenta facilmente de qualquer diretório, você pode adicionar o diretório onde os arquivos estão ao seu PATH do sistema.

#### **No Windows:**

1. Mantenha o fix\_mojibake.bat e o fix\_mojibake\_tool.py juntos.  
2. Adicione a pasta contendo estes arquivos à variável de ambiente **Path** (pesquise por "Editar as variáveis de ambiente do sistema").  
3. Após reiniciar o terminal, você pode usar o comando fix\_mojibake (sem o .py ou python) de qualquer lugar.

#### **No Linux/macOS:**

1. Crie um diretório de binários pessoais, se não existir (ex: mkdir \~/bin).  
2. Copie o script para este diretório (ex: cp fix\_mojibake\_tool.py \~/bin/).  
3. Adicione a linha export PATH="$HOME/bin:$PATH" ao seu arquivo de shell (.bashrc, .zshrc, etc.).  
4. Para usar, chame com o interpretador Python: python fix\_mojibake\_tool.py \<caminho\_do\_alvo\>.

### **Modos de Execução**

| Argumento/Flag | Descrição |
| :---- | :---- |
| \<caminho\_do\_alvo\> | **Obrigatório**. Caminho do arquivo ou diretório que você deseja escanear/corrigir. |
| \--backup | **Opcional**. Cria um backup dos arquivos originais na pasta encoding\_changes/. |
| \--log | **Opcional**. Gera um relatório detalhado (log) das alterações realizadas na pasta encoding\_changes/. |
| \--restore-backup | **Opcional**. Reverte todas as alterações copiando o conteúdo da pasta encoding\_changes de volta para o local original. |

#### **Exemplos de Uso CLI:**

| Cenário | Comando de Exemplo |
| :---- | :---- |
| Corrigir uma pasta inteira (meu\_projeto), com log e backup | fix\_mojibake meu\_projeto \--backup \--log (Windows) |
| Corrigir um único arquivo (data.csv), sem backup | python fix\_mojibake\_tool.py ./data/data.csv (Linux/macOS) |
| Reverter alterações feitas na pasta logs | python fix\_mojibake\_tool.py logs \--restore-backup |

### **Modo Interativo**

Execute o script sem flags para ser guiado por prompts:

fix\_mojibake \# Ou python fix\_mojibake\_tool.py

## **💾 Detalhes do Backup e Restauração**

Quando você usa a flag \--backup, uma pasta especial é criada para todos os arquivos de controle:

### **Localização:**

A pasta de controle é sempre nomeada encoding\_changes.

* **Alvo é um Diretório:** \[caminho\_do\_diretorio\_alvo\]/encoding\_changes/  
* **Alvo é um Arquivo:** \[diretorio\_pai\_do\_arquivo\]/encoding\_changes/

### **Estrutura e Log:**

* O backup mantém a estrutura de pastas original.  
* O log é nomeado com a data/hora da execução e detalha o "diff" (antigo vs. novo) de cada linha corrigida.