# Doctrine model

Read by Symfony AI Mate, which adds it to the instructions of the coding agent.

- Before writing a query, a migration or an entity, call `doctrine-describe-entity`: do not guess a column name.
- From a column seen in SQL, call `doctrine-find-column` to get the property.
- The listeners, triggers and foreign key actions it lists are the declared ones. Search the code for bulk updates before saying that nothing writes a field.
