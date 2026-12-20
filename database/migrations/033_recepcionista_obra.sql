IF COL_LENGTH(N'prc.Obras', N'IdResponsableRecepcion') IS NULL
    ALTER TABLE prc.Obras ADD IdResponsableRecepcion UNIQUEIDENTIFIER NULL;
GO
IF OBJECT_ID(N'prc.FK_Obras_ResponsableRecepcion', N'F') IS NULL
    ALTER TABLE prc.Obras WITH CHECK ADD CONSTRAINT FK_Obras_ResponsableRecepcion
        FOREIGN KEY (IdResponsableRecepcion) REFERENCES sis.Usuarios(IdUsuario);
