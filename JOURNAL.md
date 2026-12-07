# Journal entre Claude et Moi
 
 Ce fichier ne doit pas étre suivi ni modifié par Claude.

[Retour au README](README.md)

 ## Etape 1

 branch `feature/01-choice-instruments/`

 ### Actions

 On a rempli le `CLAUDE.md` avec nos choix d'instruments.

 Ensuite:

    claude
    Shift+Tab vers manual
    /context
    /clear
    /init
    => corriger
    -> ok
    -> Modifie PLAN.md car il n'est pas a jour.

## Etape 2

branch `feature/02-repare-with-doctor`

### Actions

Création du fichier `JOURNAL.md`, gui va lister notre conversation avec Claude

   claude
   /doctor
   => 1. réparè tout
   => 2. Mode Manuel pour le moment
   /clear
   /context

   ### Etape 3

   branch `feature/03-repare-with-doctor`
  
  #### Actions
   
     claude
     -> ou en sommes nous
     => oui, lance l'agent devops
     ok on commit

### Etape 4

branch `feature/04-install-symfony`

Plan etape 2

### Actions 

  claude
  -> Prochaine étap: 1 l'étape 2, le squelette   
   
Création d'un fichier de raccourci sous `wsl` (`/home/formaweb/TP-instruments-exemple-classe2`)

```bash
nano ~/.bashrc
# Docker alias
alias dup='docker compose up -d --build'
alias ddo='docker compose down'
alias uphp='docker compose exec php bash'
```

commande `ddo`

### Etape 5
Plan etape 3

   claude
   


